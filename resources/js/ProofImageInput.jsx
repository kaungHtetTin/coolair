import React,{useEffect,useRef,useState} from 'react';
import {tr} from './i18n';
import {Field,Btn,ErrorBox} from './shared';
import {compressProofImage} from './proof-image';

export default function ProofImageInput({value,onChange,onBusyChange,label='Proof image (optional)',imageLabel='Proof image',transparent=false}) {
  const [busy,setBusy]=useState(false),[error,setError]=useState('');
  const sequence=useRef(0);
  useEffect(()=>()=>{sequence.current++;},[]);
  return <Field label={tr(label)} wide><input type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={async e=>{const file=e.target.files?.[0];e.target.value='';if(!file)return;const current=++sequence.current;setBusy(true);onBusyChange(true);setError('');try{const image=await compressProofImage(file,{transparent});if(current===sequence.current)onChange(image);}catch(error){if(current===sequence.current)setError(error.message);}finally{if(current===sequence.current){setBusy(false);onBusyChange(false);}}}}/>
    <small className="muted">{tr(busy?'Compressing image…':'Images are compressed automatically to 250 KB or less.')}</small><ErrorBox error={error}/>
    {value&&<div className="proof-image-preview"><img src={value.data} alt={tr(imageLabel)}/><div><span>{value.name} · {Math.ceil(value.size/1000)} KB</span><Btn onClick={()=>onChange(null)}>{tr('Remove image')}</Btn></div></div>}
  </Field>;
}
