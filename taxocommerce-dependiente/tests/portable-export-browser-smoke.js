'use strict';
const assert = require('node:assert/strict');
const {documentBlob, newJob, addPage, partBlob} = require('../assets/portable-export.js');
async function test() {
    const header = {schema:{name:'taxocommerce_dependiente_knowledge',version:1}, source:{brain_id:'brain',checkpoint_id:'checkpoint'}, manifest:{modern_knowledge:2,portable_rules:1,l9_memory:1,legacy_lessons:0},learning_state:{status:'completed'}};
    const job = newJob({token:'checkpoint',header,bounds:{modern_knowledge:{upper:5,count:2},portable_rules:{upper:2,count:1},lesson9_memory:{upper:9,count:1},legacy_completed_lessons:{upper:0,count:0}}});
    addPage(job,{cursor:2,count:1,json:'{"source_id":1,"title":"Taladro de 18 V"}',done:false});
    assert.throws(()=>addPage(job,{cursor:2,count:1,json:'{"source_id":1}',done:false}), /export_count_changed/);
    assert.equal(job.processed,1,'Failed request cannot advance progress or duplicate data');
    addPage(job,{cursor:5,count:1,json:'{"source_id":2,"title":"Batería"}',done:true});
    addPage(job,{cursor:2,count:1,json:'{"rule_key":"r1"}',done:true});
    addPage(job,{cursor:9,count:1,json:'{"product_id":1,"active":1}',done:true});
    addPage(job,{cursor:0,count:0,json:'',done:true});
    assert.equal(job.index,4);
    assert.equal(job.processed,4);
    const full = JSON.parse(await documentBlob(header,job.groups).text());
    assert.deepEqual(full.schema,header.schema);
    assert.deepEqual(full.modern_knowledge,[{source_id:1,title:'Taladro de 18 V'},{source_id:2,title:'Batería'}]);
    assert.deepEqual(full.portable_rules,[{rule_key:'r1'}]);
    assert.deepEqual(full.lesson9_memory,[{product_id:1,active:1}]);
    assert.deepEqual(full.legacy_completed_lessons,[]);
    const reconstructed = {modern_knowledge:[],portable_rules:[],lesson9_memory:[],legacy_completed_lessons:[]};
    for(let i=0;i<job.parts.length;i++){
        const doc=JSON.parse(await partBlob(job,job.parts[i],i).text());
        assert.deepEqual(doc.schema,header.schema);
        assert.equal(doc.source.checkpoint_id,'checkpoint');
        assert.equal(doc.export_part.number,i+1);
        for(const key of Object.keys(reconstructed)) reconstructed[key].push(...doc[key]);
    }
    for(const key of Object.keys(reconstructed)) assert.deepEqual(reconstructed[key],full[key]);
    const inconsistent=newJob({token:'checkpoint',header,bounds:job.bounds});
    assert.throws(()=>addPage(inconsistent,{cursor:5,count:1,json:'{"source_id":1}',done:true}), /export_count_changed/);
    assert.equal(inconsistent.processed,0);
    console.log('PASS: full v1 JSON, smaller importable JSON parts, Unicode, duplicate prevention and count mismatch.');
}
test().catch(error=>{console.error(error);process.exitCode=1;});
