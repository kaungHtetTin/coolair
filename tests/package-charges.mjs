import assert from 'node:assert/strict';
import {appendPackageCharges} from '../resources/js/package-charges.js';
const blank={uid:'blank',catalog_id:'',description:'',section:'General',unit:'No',quantity:'1',rate:0,equipment:{equipment_quantity:'1'}};
const added=[{uid:'new1',description:'Pipe',quantity:'2',rate:5000},{uid:'new2',description:'Work',quantity:'1',rate:20000}];
assert.deepEqual(appendPackageCharges([blank],added),added,'Replace untouched initial charge');
for (const patch of [{description:'Custom'},{quantity:'2'},{rate:100},{origin_id:4},{catalog_id:2},{section:'Room 1'},{equipment:{brand:'Saved brand'}}]) {
  const existing={...blank,...patch};assert.deepEqual(appendPackageCharges([existing],added),[existing,...added],'Preserve entered and source-linked work');
}
assert.equal(appendPackageCharges([blank,blank],added).length,4,'Preserve manually added blank rows');
assert.throws(()=>appendPackageCharges(Array(249).fill(added[0]),added),/250/,'Block over-limit expansion');
assert.equal(appendPackageCharges(Array(248).fill(added[0]),added).length,250);
assert.equal(blank.description,'','Do not mutate existing row');
console.log('Passed package expansion: untouched starter, existing work, source links, input immutability, 250-charge limit.');
