import CatalogImport from './CatalogImport';
import React,{useState} from 'react';
import {Plus,Pencil,Trash2} from 'lucide-react';
import {tr} from './i18n';
import {isSuperadmin,isManager} from './roles';
import {api,Input,Btn,PageHead,Panel,Empty,FormModal,Confirm,useLoad,Loading,ErrorBox} from './shared';

export function Services({boot,refresh,notify,filters,setFilters}) {
  const canManage=isManager(boot.user);
  const [editing,setEditing]=useState(null),[deleting,setDeleting]=useState(null);
  const q=filters.q||'',page=filters.page||1;
  const {data,error,reload}=useLoad(()=>api('lookup',{resource:'catalog',kind:'service',q,page},'GET'),[q,page]);
  const rows=data?.rows.map(option=>option.record)||[],total=data?.total||0;
  const pages=Math.max(1,Math.ceil(total/25)),current=page;
  return <><PageHead title={tr('Services')} action={canManage&&<><CatalogImport scope="services" onDone={async()=>{await refresh();setFilters({q:'',page:1});reload();}} notify={notify}/><Btn variant="primary" onClick={()=>setEditing({name:''})}><Plus size={16}/> {tr('Add service')}</Btn></>}/>
    <Panel><div className="filters"><Input label={tr('Search records')} placeholder={tr('Search services…')} value={q} onChange={e=>setFilters({q:e.target.value,page:1})}/><span className="muted">{tr('{count} records',{count:total})}</span></div>
      <ErrorBox error={error}/>{!data&&!error?<Loading/>:rows.length?<div className="table-wrap"><table><thead><tr><th>{tr('No.')}</th><th>{tr('Service')}</th><th>{tr('Action')}</th></tr></thead><tbody>{rows.map((row,index)=><tr key={row.id}><td>{(current-1)*25+index+1}</td><td>{row.name}</td><td>{canManage?<div className="actions"><Btn onClick={()=>setEditing({id:row.id,name:row.name})} aria-label={tr('Edit {name}',{name:row.name})}><Pencil size={14}/> {tr('Edit')}</Btn>{isSuperadmin(boot.user)&&<Btn variant="danger" onClick={()=>setDeleting(row)} aria-label={tr('Delete {name}',{name:row.name})}><Trash2 size={14}/> {tr('Delete')}</Btn>}</div>:<span className="muted">{tr('Read only')}</span>}</td></tr>)}</tbody></table></div>:data&&<Empty text={tr('No services found.')}/>}
      <div className="pagination"><span>{tr('{count} records',{count:total})}</span><div className="actions"><Btn disabled={!data||current===1} onClick={()=>setFilters({...filters,page:current-1})}>{tr('Previous')}</Btn><span>{current}</span><Btn disabled={!data||current>=pages} onClick={()=>setFilters({...filters,page:current+1})}>{tr('Next')}</Btn></div></div>
    </Panel>
    {editing&&<FormModal title={tr(editing.id?'Edit service':'Add service')} onClose={()=>setEditing(null)} onSave={async()=>{await api('save-service',editing);await refresh();setFilters({...filters,page:1});reload();notify(tr('Record saved.'));}}><Input label={tr('Service')} required maxLength={200} value={editing.name} onChange={e=>setEditing({...editing,name:e.target.value})}/></FormModal>}
    {deleting&&<Confirm title={tr('Delete service')} message={tr('Delete service “{name}”?',{name:deleting.name})} onClose={()=>setDeleting(null)} onConfirm={async()=>{await api('delete-service',{id:deleting.id});await refresh();setFilters({...filters,page:1});reload();notify(tr('Service deleted.'));}}/>}
  </>;
}
