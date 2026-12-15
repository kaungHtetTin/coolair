import React,{useState} from 'react';
import {Plus,Pencil,Trash2} from 'lucide-react';
import {tr} from './i18n';
import {isSuperadmin} from './roles';
import {api,key,money,Input,Select,Textarea,Btn,Badge,ErrorBox,Empty,PageHead,Panel,FormModal,Confirm,useLoad,Loading,Pagination} from './shared';

const blankItem=()=>({uid:key(),catalog_id:'',description:'',unit:'No',quantity:'1',rate:0});
export function Packages({boot,notify,filters,setFilters}) {
  const [editing,setEditing]=useState(null),[availability,setAvailability]=useState(null),[error,setError]=useState('');
  const {data,error:loadError,reload}=useLoad(()=>api('lookup',{resource:'packages',manage:1,active_only:0,...filters},'GET'),[JSON.stringify(filters)]);
  const edit=async id=>{setError('');try{setEditing(id?await api('package',{id},'GET'):{name:'',description:'',items:[blankItem()]});}catch(e){setError(e.message);}};
  return <><PageHead title={tr('Packages')} subtitle={tr('Save groups of items to add to an invoice together.')} action={<Btn variant="primary" onClick={()=>edit()}><Plus size={16}/>{tr('Add package')}</Btn>}/>
    <ErrorBox error={error}/><Panel><div className="filters"><Input label={tr('Search records')} value={filters.q||''} onChange={e=>setFilters({q:e.target.value,page:1})}/></div><ErrorBox error={loadError}/>
      {!data&&!loadError?<Loading/>:data?.rows.length?<div className="table-wrap"><table><thead><tr><th>{tr('Package')}</th><th>{tr('Items')}</th><th>{tr('Status')}</th><th>{tr('Actions')}</th></tr></thead><tbody>{data.rows.map(({record:r})=><tr key={r.id}><td><strong>{r.name}</strong><small>{r.description}</small></td><td>{r.item_count}</td><td><Badge value={r.active?'active':'inactive'}/></td><td><div className="actions"><Btn onClick={()=>edit(r.id)} aria-label={tr('Edit {name}',{name:r.name})}><Pencil size={14}/>{tr('Edit')}</Btn>{isSuperadmin(boot.user)&&<Btn variant={r.active?'danger':''} onClick={()=>setAvailability(r)}>{tr(r.active?'Archive package':'Restore package')}</Btn>}</div></td></tr>)}</tbody></table></div>:data&&<Empty text={tr('No packages found.')}/>}
      <Pagination data={data} onPage={page=>setFilters({...filters,page})}/>
    </Panel>
    {editing&&<PackageEditor initial={editing} onClose={()=>setEditing(null)} onSaved={()=>{reload();notify(tr('Package saved.'));}}/>}
    {availability&&<Confirm title={tr(availability.active?'Archive package':'Restore package')} message={tr(availability.active?'Archive this package? Saved invoices keep their existing items.':'Restore this package for selection?')} onClose={()=>setAvailability(null)} onConfirm={async()=>{await api('package-availability',{id:availability.id,active:availability.active?0:1});reload();notify(tr('Package updated.'));}}/>}
  </>;
}

function PackageEditor({initial,onClose,onSaved}) {
  const [form,setForm]=useState(()=>({...initial,items:initial.items.map(item=>({...item,uid:key(),quantity:item.quantity_input??item.quantity}))}));
  const change=(field,value)=>setForm(f=>({...f,[field]:value}));
  const itemChange=(index,patch)=>setForm(f=>({...f,items:f.items.map((item,i)=>i===index?{...item,...patch}:item)}));
  const total=form.items.reduce((sum,item)=>sum+Math.round(Number(item.quantity||0)*Number(item.rate||0)),0);
  return <FormModal title={tr(form.id?'Edit package':'Add package')} onClose={onClose} onSave={async()=>{await api('save-package',form);onSaved();}}>
    <Input label={tr('Package name')} required maxLength={150} value={form.name} onChange={e=>change('name',e.target.value)}/>
    <Textarea label={tr('Description')} maxLength={2000} value={form.description} onChange={e=>change('description',e.target.value)}/>
    <p className="wide muted">{tr('Package quantities and rates are copied to new invoice charges. You can adjust them before saving the invoice.')}</p>
    <div className="wide stack">{form.items.map((item,index)=><section className="line-editor" key={item.uid}><div className="line-head"><strong>{tr('Item {count}',{count:index+1})}</strong><span>{money(Math.round(Number(item.quantity||0)*Number(item.rate||0)))}</span><Btn aria-label={tr('Remove package item {count}',{count:index+1})} disabled={form.items.length===1} onClick={()=>change('items',form.items.filter((_,i)=>i!==index))}><Trash2 size={15}/></Btn></div><div className="form-grid">
      <Select label={tr('Catalog item')} resource="catalog" required value={item.catalog_id} onChange={(e,option)=>{const record=option?.record;itemChange(index,record?{catalog_id:record.id,description:[record.name,record.specification].filter(Boolean).join(' — '),unit:record.unit,rate:record.price}:{catalog_id:''});}}/>
      <Input label={tr('Description')} required maxLength={1000} value={item.description} onChange={e=>itemChange(index,{description:e.target.value})}/>
      <Input label={tr('Quantity')} required type="number" min="0.001" max="1000000" step="0.001" value={item.quantity} onChange={e=>itemChange(index,{quantity:e.target.value})}/>
      <Input label={tr('Unit')} required maxLength={30} value={item.unit} onChange={e=>itemChange(index,{unit:e.target.value})}/>
      <Input label={tr('Rate (whole MMK)')} required type="number" min="0" max="100000000" step="1" value={item.rate} onChange={e=>itemChange(index,{rate:e.target.value})}/>
    </div>{item.catalog_active===0&&<ErrorBox error={tr('This catalog item is archived. Choose an active item.')}/>}</section>)}
    <Btn disabled={form.items.length>=250} onClick={()=>change('items',[...form.items,blankItem()])}><Plus size={15}/>{tr('Add package item')}</Btn><div className="summary-row total"><span>{tr('Package total')}</span><strong>{money(total)}</strong></div></div>
  </FormModal>;
}
