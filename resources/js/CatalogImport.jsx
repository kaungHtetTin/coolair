import React,{useState} from 'react';
import {Upload} from 'lucide-react';
import {tr,enumText} from './i18n';
import {api,Btn,Modal,Field,ErrorBox,money} from './shared';

export default function CatalogImport({scope='catalog',onDone,notify}) {
  const [open,setOpen]=useState(false),[file,setFile]=useState(null),[result,setResult]=useState(null),[busy,setBusy]=useState(false),[error,setError]=useState('');
  const close=()=>{if(!busy){setOpen(false);setFile(null);setResult(null);setError('');}};
  const submit=async mode=>{
    if(busy||!file)return;
    setBusy(true);setError('');
    try {
      const data=new FormData();data.append('file',file);data.append('scope',scope);data.append('mode',mode);
      const response=await api('import-catalog',data);
      setResult(response);
      if(mode==='import'&&!response.errors.length){
        // Clear the file before refreshing so an interrupted refresh cannot repeat submission.
        setFile(null);setOpen(false);setResult(null);
        notify(tr('Imported {count} records. Skipped {skipped} duplicates.',{count:response.imported,skipped:response.skipped}));
        await onDone();
      }
    } catch(e){setError(e.message);} finally{setBusy(false);}
  };
  const template=scope==='services'?'name\r\nInstallation\r\nMaintenance\r\n':'name,kind,category,specification,unit,price\r\nCopper pipe,material,Piping,1/4 inch,Ft,5000\r\nInstallation,service,,,Job,0\r\n';
  return <><Btn onClick={()=>setOpen(true)}><Upload size={16}/>{tr('Import Excel / CSV')}</Btn>{open&&<Modal title={tr(scope==='services'?'Import services':'Import products & services')} onClose={close}>
    <div className="modal-body stack">
      <p>{tr('Upload Excel (.xlsx, .xls) or UTF-8 CSV. Maximum 2 MB and 5,000 rows. Only the first worksheet is read.')}</p>
      <a className="btn" download={scope==='services'?'services-template.csv':'products-services-template.csv'} href={`data:text/csv;charset=utf-8,${encodeURIComponent('\uFEFF'+template)}`}>{tr('Download CSV template')}</a>
      <p className="muted">{tr('Keep the template headers. Name is required. Prices are whole MMK. New records are active; existing and repeated records are skipped.')}</p>
      {scope==='catalog'&&<p className="muted">{tr('Types: material, equipment, service, gas, transport. Blank type defaults to material. Service specifications are ignored.')}</p>}
      <Field label={tr('Excel or CSV file')}><input type="file" accept=".xlsx,.xls,.csv" disabled={busy} onChange={e=>{setResult(null);setError('');const selected=e.target.files?.[0];if(selected&&selected.size>2097152){setError('Choose a file up to 2 MB.');setFile(null);e.target.value='';}else setFile(selected||null);}}/></Field>
      <ErrorBox error={error}/>
      {result&&<div aria-live="polite" className="stack">
        <p>{tr('{count} ready to import. {skipped} duplicates skipped.',{count:result.ready,skipped:result.skipped})}</p>
        {result.errors.length>0&&<div className="error" role="alert"><strong>{tr('Nothing was imported. Correct these rows and preview again.')}</strong><ul>{result.errors.map(issue=><li key={issue.row}>{tr('Row {row}:',{row:issue.row})} {tr(issue.message)}</li>)}</ul></div>}
        {result.preview.length>0&&<><p className="muted">{tr('Preview of the first 10 new records')}</p><div className="table-wrap"><table><thead><tr><th>{tr('Item')}</th><th>{tr('Type')}</th><th>{tr('Unit')}</th><th>{tr('Default price')}</th></tr></thead><tbody>{result.preview.map((row,i)=><tr key={i}><td>{row.name}<small>{row.specification}</small></td><td>{enumText(row.kind)}</td><td>{row.unit}</td><td>{money(row.price)}</td></tr>)}</tbody></table></div></>}
      </div>}
    </div>
    <div className="modal-foot"><Btn onClick={close} disabled={busy}>{tr('Cancel')}</Btn><Btn disabled={busy||!file} onClick={()=>submit('preview')}>{tr(busy?'Processing…':'Preview file')}</Btn><Btn variant="primary" disabled={busy||!file||!result||result.errors.length>0||result.ready===0||!navigator.onLine} onClick={()=>submit('import')}>{tr('Import records')}</Btn></div>
  </Modal>}</>;
}
