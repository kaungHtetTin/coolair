<?php
declare(strict_types=1);
namespace App\Services;

use Mini\Database as DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class CatalogImport
{
    public const MAX_ROWS=5000;
    public const MAX_BYTES=2097152;

    public static function upload(array $file,array $data): array {
        Business::manager();
        if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'')) Business::fail('Choose a file up to 2 MB.');
        if (filesize($file['tmp_name'])>self::MAX_BYTES) Business::fail('Choose a file up to 2 MB.');
        $mode=Business::text($data,'mode',true,20);
        if (!in_array($mode,['preview','import'],true)) Business::fail('Invalid import mode.');
        $scope=Business::text($data,'scope',true,20);
        if (!in_array($scope,['catalog','services'],true)) Business::fail('Invalid import scope.');
        $rows=self::read($file['tmp_name'],$file['name']??'');
        return self::process($rows,$scope,$mode==='import');
    }

    public static function read(string $path,string $name): array {
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if (!in_array($ext,['csv','xlsx','xls'],true)) Business::fail('Use an Excel (.xlsx, .xls) or CSV file.');
        if ($ext==='csv') {
            $handle=fopen($path,'rb');
            try {
                $first=fgets($handle);rewind($handle);
                $delimiter=',';$best=0;
                foreach ([',',';',"\t"] as $candidate) {
                    $count=count(str_getcsv($first?:'', $candidate,'"',''));
                    if ($count>$best) {$delimiter=$candidate;$best=$count;}
                }
                $rows=[];
                while (($row=fgetcsv($handle,0,$delimiter,'"',''))!==false) {
                    $rows[]=$row;
                    if (count($rows)>self::MAX_ROWS+1 || count($row)>20) Business::fail('Use at most 5,000 rows and 20 columns.');
                }
                return $rows;
            } finally {fclose($handle);}
        }
        $book=null;
        try {
            if ($ext==='xlsx') {
                $zip=new \ZipArchive();
                if ($zip->open($path)!==true) Business::fail('The Excel file could not be read. Save it again or use CSV.');
                try {
                    $bytes=0;
                    for ($i=0;$i<$zip->numFiles;$i++) {
                        $bytes+=($zip->statIndex($i)['size']??0);
                        if ($bytes>33554432) Business::fail('The Excel file could not be read. Save it again or use CSV.');
                    }
                } finally {$zip->close();}
            }
            $reader=IOFactory::createReader($ext==='xlsx'?'Xlsx':'Xls');
            $reader->setReadDataOnly(true);
            $sheets=$reader->listWorksheetInfo($path);
            if (!$sheets) Business::fail('The spreadsheet is empty.');
            $sheet=$sheets[0];
            if ($sheet['totalRows']>self::MAX_ROWS+1 || $sheet['totalColumns']>20) Business::fail('Use at most 5,000 rows and 20 columns.');
            $reader->setLoadSheetsOnly($sheet['worksheetName']);
            $book=$reader->load($path);
            // Never calculate formulas from uploaded workbooks.
            return $book->getSheet(0)->toArray(null,false,false,false);
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getCode()===422) throw $e;
            Business::fail('The Excel file could not be read. Save it again or use CSV.');
        } finally {$book?->disconnectWorksheets();}
    }

    public static function process(array $rows,string $scope,bool $commit=false): array {
        Business::manager();
        if (!in_array($scope,['catalog','services'],true)) Business::fail('Invalid import scope.');
        if (count($rows)>self::MAX_ROWS+1) Business::fail('Use at most 5,000 rows and 20 columns.');
        return DB::transaction(function () use ($rows,$scope,$commit) {
            $header=array_shift($rows)??[];
            $header=array_map(fn($v)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',(string)$v))),$header);
            $allowed=['name','kind','category','specification','unit','price'];
            if (!in_array('name',$header,true) || count($header)!==count(array_unique($header)) || array_diff($header,$allowed)) Business::fail('Use the template column headers. The name column is required.');
            $normalize=fn($v)=>mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$v)));
            $identity=fn($r)=>json_encode([$r['kind'],$normalize($r['name']),$r['kind']==='service'?'':$normalize($r['unit']),$r['kind']==='service'?'':$normalize($r['specification'])],JSON_UNESCAPED_UNICODE);
            $seen=[];
            foreach (DB::fetchAll('SELECT * FROM catalog') as $record) $seen[$identity($record)]=true;
            $valid=[];$errors=[];$skipped=0;
            foreach ($rows as $index=>$values) {
                if (!array_filter($values,fn($v)=>$v!==null && trim((string)$v)!=='')) continue;
                $line=$index+2;
                try {
                    if (count($values)>count($header) && array_filter(array_slice($values,count($header)),fn($v)=>trim((string)$v)!=='')) Business::fail('Too many values in this row.');
                    $data=array_combine($header,array_pad(array_slice($values,0,count($header)),count($header),''));
                    foreach ($data as $value) {
                        if (!mb_check_encoding((string)$value,'UTF-8')) Business::fail('Save CSV files with UTF-8 encoding.');
                        if (preg_match('/^\s*=/u',(string)$value)) Business::fail('Replace formulas with plain values before importing.');
                    }
                    $kind=strtolower(Business::text($data,'kind',false,30))?:($scope==='services'?'service':'material');
                    if (!in_array($kind,['material','equipment','service','gas','transport'],true) || ($scope==='services' && $kind!=='service')) Business::fail('Choose a valid item type for this import.');
                    $name=Business::text($data,'name',true,200);
                    if ($kind==='service') $name=trim(preg_replace('/\s+/u',' ',$name));
                    $record=['kind'=>$kind,'name'=>$name,'category'=>Business::text($data,'category',false,100),'specification'=>Business::text($data,'specification',false,2000),'unit'=>Business::text($data,'unit',false,30)?:($kind==='service'?'Job':'No'),'price'=>Business::integer(($data['price']??'')===''?0:$data['price'],0,100000000),'active'=>1];
                    if ($kind==='service') $record['specification']='';
                    $key=$identity($record);
                    if (isset($seen[$key])) {$skipped++;continue;}
                    $seen[$key]=true;$valid[]=$record;
                } catch (\RuntimeException $e) {
                    if ($e->getCode()!==422) throw $e;
                    $errors[]=['row'=>$line,'message'=>$e->getMessage()];
                }
            }
            $result=['ready'=>count($valid),'skipped'=>$skipped,'errors'=>$errors,'preview'=>array_slice($valid,0,10),'imported'=>0];
            if (!$valid && !$skipped && !$errors) Business::fail('The spreadsheet is empty.');
            if ($commit && !$errors) {
                foreach ($valid as $record) {
                    $id=DB::insert('catalog',$record);
                    Business::audit('created','catalog',$id,['after'=>$record,'source'=>'spreadsheet_import']);
                }
                $result['imported']=count($valid);
            }
            return $result;
        });
    }
}
