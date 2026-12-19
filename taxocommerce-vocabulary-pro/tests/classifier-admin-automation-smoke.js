/* Node fixture: late initialization, transient HTTP failure and live scan progress. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../modules/vocabulary/assets/classifier-bulk.js'), 'utf8');

async function run(readyState) {
    const timers = [];
    const fields = {};
    let domReady;
    let calls = 0;
    let reloads = 0;
    const panel = {dataset:{status:'running',url:'/ajax',run:'existing',nonce:'nonce'},querySelector(k){return fields[k] ||= {textContent:'',value:0};}};
    const doc = {readyState,getElementById(id){return id==='tcv-classifier-live'?panel:null;},querySelectorAll(){return [];},addEventListener(name,fn){assert.equal(name,'DOMContentLoaded');domReady=fn;}};
    const win = {setTimeout(fn,delay){timers.push({fn,delay});},location:{reload(){reloads++;}}};
    async function fetch(url, req) {
        assert.equal(req.body.get('run'),'existing');
        assert.equal(req.body.get('action'),'tcv_classifier_run_tick');
        calls++;
        if (calls===1) return {ok:false,status:503,json:async()=>{throw new Error('HTML');}};
        return {ok:true,status:200,json:async()=>({success:true,data:{status:calls===3?'completed':'running',processed:calls===3?100:70,total:100,classified:70,labels:3,attributes:5,excluded:0,failed:0,message:'',next:'UTC next',last:'70 · 2 s',delay:15}})};
    }
    vm.runInNewContext(source,{window:win,document:doc,fetch,URLSearchParams});
    if (readyState==='loading') {assert.equal(timers.length,0);domReady();}
    assert.equal(timers[0].delay,5000);
    await timers.shift().fn();
    assert.equal(timers[0].delay,30000);
    await timers.shift().fn();
    assert.equal(fields['[data-scan-progress]'].value,70);
    assert.equal(fields['[data-scan-last]'].textContent,'70 · 2 s');
    assert.equal(fields['[data-scan-next]'].textContent,'UTC next');
    assert.equal(timers[0].delay,15000);
    await timers.shift().fn();
    assert.equal(reloads,1);
    assert.equal(timers.length,0);
}
async function prolongedFailure() {
    const timers = [];
    let calls = 0;
    let reloads = 0;
    const field = {textContent:'',value:0};
    const panel = {dataset:{status:'running',url:'/ajax',run:'existing',nonce:'nonce'},querySelector(){return field;}};
    const doc = {readyState:'complete',getElementById(id){return id==='tcv-classifier-live'?panel:null;},querySelectorAll(){return [];}};
    const win = {setTimeout(fn,delay){timers.push({fn,delay});},location:{reload(){reloads++;}}};
    async function fetch() {
        calls++;
        return {ok:false,status:calls <= 6 ? 503 : 403,json:async()=>({success:false,data:{message:'failure'}})};
    }
    vm.runInNewContext(source,{window:win,document:doc,fetch,URLSearchParams});
    for (let i=1;i<=6;i++) {
        await timers.shift().fn();
        assert.equal(timers[0].delay,i<=5?30000:120000);
    }
    await timers.shift().fn();
    assert.equal(timers.length,0);
    assert.equal(reloads,0);
}
(async()=>{await run('loading');await run('complete');await prolongedFailure();console.log('Classifier browser startup, retry and live metrics: PASS');})().catch(err=>{console.error(err);process.exitCode=1;});
