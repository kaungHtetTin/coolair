<?php
declare(strict_types=1);
namespace App\Services;
use Mini\Database as DB;
use App\Services\Business as B;

final class Packages
{
    public static function find(int $id,bool $forDocument=false): array {
        if ($forDocument) B::prepareDocuments(); else B::manager();
        $package=DB::fetch('SELECT * FROM packages WHERE id=?',[$id]);
        if (!$package || ($forDocument && !$package['active'])) B::fail('Package not found.',404);
        $package['items']=DB::fetchAll('SELECT p.*,c.name catalog_name,c.active catalog_active FROM package_items p JOIN catalog c ON c.id=p.catalog_id WHERE p.package_id=? ORDER BY p.position,p.id',[$id]);
        if ($forDocument && (!$package['items'] || array_filter($package['items'],fn($line)=>!$line['catalog_active']))) B::fail('This package contains unavailable items. Ask an administrator to update it.');
        foreach ($package['items'] as &$line) $line['quantity_input']=rtrim(rtrim(number_format($line['quantity']/1000,3,'.',''),'0'),'.');
        unset($line);
        return $package;
    }

    public static function save(array $data): array {
        B::manager();
        return DB::transaction(function () use ($data) {
            $id=B::integer($data['id']??0);
            $old=$id?self::find($id):null;
            $name=trim(preg_replace('/\s+/u',' ',B::text($data,'name',true,150)));
            if ($name==='') B::fail('Choose a package name.');
            foreach (DB::fetchAll('SELECT id,name FROM packages WHERE id<>?',[$id]) as $record) {
                if (mb_strtolower($record['name'])===mb_strtolower($name)) B::fail('This package name already exists.');
            }
            $items=$data['items']??null;
            if (!is_array($items) || count($items)<1 || count($items)>250 || !array_is_list($items)) B::fail('Add between 1 and 250 package items.');
            $lines=[];$total=0;
            foreach ($items as $position=>$item) {
                if (!is_array($item)) B::fail('Invalid package item.');
                $catalog=B::integer($item['catalog_id']??0,1);
                if (!DB::fetchValue('SELECT COUNT(*) FROM catalog WHERE id=? AND active=1',[$catalog])) B::fail('Choose an active catalog item for every package item.');
                $quantity=B::scaled($item['quantity']??'');
                if ($quantity<=0) B::fail('Line quantities must be greater than zero.');
                $rate=B::integer($item['rate']??0,0,100000000);
                $total+=intdiv($quantity*$rate+500,1000);
                $lines[]=['catalog_id'=>$catalog,'description'=>B::text($item,'description',true,1000),'unit'=>B::text($item,'unit',true,30),'quantity'=>$quantity,'rate'=>$rate,'position'=>$position];
            }
            if ($total>100000000000) B::fail('Document total exceeds the supported limit.');
            $row=['name'=>$name,'description'=>B::text($data,'description',false,2000)];
            if ($id) DB::update('packages',$id,$row); else $id=DB::insert('packages',$row);
            DB::statement('DELETE FROM package_items WHERE package_id=?',[$id]);
            foreach ($lines as $line) DB::insert('package_items',$line+['package_id'=>$id]);
            B::audit($old?'updated':'created','package',$id,['before'=>$old,'after'=>self::find($id)]);
            return ['id'=>$id];
        });
    }

    public static function availability(array $data): array {
        B::superadmin();
        return DB::transaction(function () use ($data) {
            $id=B::integer($data['id']??0,1);$old=self::find($id);
            $active=B::integer($data['active']??'',0,1);
            DB::update('packages',$id,['active'=>$active]);
            if ($old['active']!==$active) B::audit($active?'restored':'archived','package',$id,['before'=>['active'=>$old['active']],'after'=>['active'=>$active]]);
            return ['ok'=>true];
        });
    }
}
