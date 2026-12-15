export function appendPackageCharges(existing,added) {
  const untouched=line=>!line.origin_id&&!line.catalog_id&&!line.description&&line.section==='General'&&line.unit==='No'&&Number(line.quantity)===1&&Number(line.rate)===0&&!Object.entries(line.equipment||{}).some(([field,value])=>value&&!(field==='equipment_quantity'&&value==='1'));
  const retained=existing.length===1&&untouched(existing[0])?[]:existing;
  if (retained.length+added.length>250) throw new Error('Adding this package would exceed 250 charges.');
  return [...retained,...added];
}
