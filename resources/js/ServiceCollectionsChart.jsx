import React from 'react';
import {tr} from './i18n';
import {money,Panel,Empty} from './shared';

export default function ServiceCollectionsChart({data}) {
  const rows=data.service_collections||[],max=Math.max(1,...rows.map(row=>row.amount));
  return <Panel title={tr('Collections by service type')}>
    <div className="service-chart-summary"><span className="muted">{data.from} – {data.to}</span><strong>{tr('Total collected')}: {money(data.collections)}</strong></div>
    {rows.length?<div className="service-chart" role="group" aria-label={tr('Collections by service type')}><ul>{rows.map((row,index)=><li key={`${row.service_id}-${row.service}-${index}`}><div className="service-chart-label"><span>{row.service_id?row.service:tr(row.service)}</span><strong>{money(row.amount)}</strong></div><div className="service-chart-track" aria-hidden="true"><div className={row.service==='Unallocated deposits'?'service-chart-bar unallocated':'service-chart-bar'} style={{width:`${row.amount/max*100}%`}}/></div></li>)}</ul><div className="service-chart-scale" aria-hidden="true"><span>{money(0)}</span><span>{money(max)}</span></div></div>:<Empty text={tr('No collections in this period.')}/>}
    <p className="muted service-chart-note">{tr('Based on payment dates. Reversed collections are excluded. Deposits without an invoice allocation are shown separately.')}</p>
  </Panel>;
}
