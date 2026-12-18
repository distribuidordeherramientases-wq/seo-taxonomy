/* Exercise the actual browser worker with 28,580 mocked server rows. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const crypto=require('node:crypto');
const source=fs.readFileSync(require('node:path').join(__dirname,'../modules/vocabulary/assets/portable-export.js'),'utf8');
async function run(total, mode, categoryId = '0') {
    const status={textContent:''}, progress={hidden:true,removeAttribute(){}}, submit={disabled:false}, cancel={hidden:true,addEventListener(){},textContent:'Cancel'};
    const scopes=['masters','product_semantic','product_attributes','product_tags','category_semantic','post_semantic','page_semantic'];
    let handler,blob,clicked=0,calls=0;
    const form={dataset:{endpoint:'/ajax',exportLabel:'Export',errorLabel:'Error'},
        querySelector(selector){return selector==='progress'?progress:selector==='[role="status"]'?status:selector==='[data-export-cancel]'?cancel:submit;},
        addEventListener(name,fn){handler=fn;}};
    class Data {
        constructor(node){this.data=node?[['_wpnonce','fixture'],['export_category_id',categoryId],...scopes.map(s=>['scope[]',s])]:[];}
        append(k,v){this.data.push([k,v]);}
        set(k,v){this.data=this.data.filter(x=>x[0]!==k);this.append(k,v);}
        get(k){return this.data.find(x=>x[0]===k)?.[1];}
        getAll(k){return this.data.filter(x=>x[0]===k).map(x=>x[1]);}
        entries(){return this.data[Symbol.iterator]();}
    }
    const context={document:{getElementById:()=>form,createElement:()=>({click(){clicked++;},remove(){}}),body:{appendChild(){}}},
        FormData:Data,AbortController,Blob,Uint8Array,URL:{createObjectURL(b){blob=b;return 'blob:fixture';},revokeObjectURL(){}},
        window:{crypto:crypto.webcrypto,setTimeout(){}},fetch:async(url,options)=>{
            const data=options.body,phase=data.get('phase');
            assert.equal(data.get('_wpnonce'),'fixture');assert.equal(data.get('action'),'tcv_portable_export_batch');assert.equal(data.get('export_category_id'),categoryId);
            assert.deepEqual(data.getAll('scope[]'),scopes);
            let result;
            if(phase==='start')result={total,ceiling:total,batch_size:100,products:true,document:{schema:{name:'taxocommerce_vocabulary_portable',version:1},manifest:{counts:{products:total}}},sections:{masters:'{"vocabulary":[]}',categories:'[]',content:'[]'}};
            if(phase==='page'){
                calls++;const after=Number(data.get('after')),count=Math.min(100,total-after);
                if(mode==='http_error'&&calls===2)return {ok:false,status:500,json:async()=>({success:false,data:{code:'fixture'}})};
                const rows=Array.from({length:count},(_,i)=>({identity:{source_id:after+i+1,sku:'SKU-'+(after+i+1)},attributes:[{attribute_slug:'voltaje',valor_numero:'18',unidad:'V'}],semantic:[],product_tags:[]}));
                if(mode==='duplicate'&&calls===2)rows[0].identity.source_id=after;
                result={rows:JSON.stringify(rows),count,cursor:after+count,done:count<100};
            }
            if(phase==='finish')result={total:mode==='changed'?total+1:total,ceiling:total};
            return {ok:true,status:200,json:async()=>({success:true,data:result})};
        }};
    vm.runInNewContext(source,context);
    await handler({preventDefault(){}});
    assert.equal(submit.disabled,false);
    if(mode){assert.equal(clicked,0);assert.equal(blob,undefined);assert.match(status.textContent,/Error/);return;}
    assert.equal(clicked,1);
    const raw=await blob.text(),doc=JSON.parse(raw);
    assert.equal(doc.sections.products.length,total);
    assert.equal(doc.sections.products.at(-1)?.identity.source_id,total||undefined);
    assert.equal(doc.manifest.fingerprint,crypto.createHash('sha256').update(JSON.stringify(doc.sections)).digest('hex'));
    assert.equal(calls,Math.floor(total/100)+1);
}
(async()=>{await run(28580);await run(0);await run(123,'', '12');await run(200);await run(201,'http_error');await run(201,'duplicate');await run(201,'changed');console.log('Portable browser export, fingerprint, full catalogue and failure guards: PASS');})().catch(error=>{console.error(error);process.exit(1);});
