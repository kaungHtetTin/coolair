import React from 'react';
import {tr} from './i18n';
import {money,Panel,Empty} from './shared';

export default function ExpenseCategoryChart({data}) {
  const rows=data.expense_categories||[],max=Math.max(1,...rows.map(row=>row.amount));
  return <Panel title={tr('Expenses by category')}>
    <div className="service-chart-summary"><span className="muted">{data.from} – {data.to}</span><strong>{tr('Total expenses')}: {money(data.expenses)}</strong></div>
    {rows.length?<div className="service-chart expense-chart" role="group" aria-label={tr('Expenses by category')}><ul>{rows.map(row=><li key={row.category}><div className="service-chart-label"><span>{row.category}</span><strong>{money(row.amount)}</strong></div><div className="service-chart-track" aria-hidden="true"><div className="service-chart-bar" style={{width:`${row.amount/max*100}%`}}/></div></li>)}</ul><div className="service-chart-scale" aria-hidden="true"><span>{money(0)}</span><span>{money(max)}</span></div></div>:<Empty text={tr('No expenses in this period.')}/>}
    <p className="muted service-chart-note">{tr('Based on entry dates. Reversed expenses are excluded.')}</p>
  </Panel>;
}
