// Run the actual PHP-rendered frontend code with an intercepted receiver.
// No real browser, live WooCommerce, network, analytics service or payments.
'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const vm = require('node:vm');
const {execFileSync} = require('node:child_process');
const fixture = path.join(__dirname, 'ecommerce-event-contract-fixture.php');

function run(scenario, options = {}) {
    const script = execFileSync('php', [fixture, scenario], {encoding:'utf8', timeout:5000});
    const events = [];
    const callbacks = {};
    const jqCallbacks = {};
    const storage = options.storage || new Map();
    const shipping = options.shipping || [];
    const hidden = options.hidden || [];
    const payment = options.payment || null;
    const form = {
        matches(selector) { return selector === 'form.checkout, form.woocommerce-checkout'; },
        querySelectorAll(selector) {
            if(selector === 'input[type="hidden"][name^="shipping_method"]') return hidden;
            if(selector === 'input[name^="shipping_method"]:checked, select[name^="shipping_method"]') return shipping;
            throw new Error('Unexpected selector: '+selector);
        },
        querySelector(selector) {
            assert.equal(selector, 'input[name="payment_method"]:checked');
            return payment;
        }
    };
    const document = {
        readyState:'complete', body:{},
        addEventListener(name,cb) { callbacks[name] = cb; }
    };
    const window = {
        gtag(command,name,params) {
            assert.equal(command,'event');
            events.push({name,params:JSON.parse(JSON.stringify(params))});
        },
        sessionStorage:{getItem(k){return storage.get(k)||null;},setItem(k,v){storage.set(k,v);}},
        jQuery(cb) { cb(() => ({on(name,fn){jqCallbacks[name]=fn;}})); },
        setTimeout(){throw new Error('Unexpected scheduled work in this scenario');},
        fetch(){throw new Error('No outbound requests in fixture');}
    };
    if(script.trim()) vm.runInNewContext(script,{document,window,URLSearchParams},{timeout:1000});
    return {events,storage,script,submit(){callbacks.submit({target:form});},
        classicSubmit(){assert.equal(jqCallbacks.checkout_place_order.call(form),true);}};
}
function event(result,name) {
    const matches=result.events.filter(e=>e.name===name);
    assert.equal(matches.length,1,'Expected exactly one '+name);
    return matches[0].params;
}
function checkPayload(payload,value,currency,id) {
    assert.equal(payload.currency,currency);
    assert.equal(payload.value,value);
    assert.equal(payload.send_to,id);
    assert.equal(payload.items[0].item_id,'99');
    assert.ok(payload.items[0].quantity>0);
}
function method(name,value,label) {return {name,value,labels:label?[{textContent:label}]:[]};}
const id='G-FIXTURE001';
let r=run('product');
checkPayload(event(r,'view_item'),30,'EUR',id);
r=run('cart');
checkPayload(event(r,'add_to_cart'),60,'EUR',id);
const cart=event(r,'view_cart');
checkPayload(cart,50,'EUR',id);
assert.equal(cart.items[0].quantity,2);
assert.equal(cart.items[0].price,25);
assert.equal(cart.items[0].discount,5);
assert.equal(cart.coupon,'FIXTURE');

r=run('checkout',{
    hidden:[method('shipping_method[0]','flat_rate:1'),method('shipping_method[1]','flat_rate:2')],
    shipping:[method('shipping_method[1]','free_shipping:3','Free shipping')],
    payment:method('payment_method','test_card','Test card')
});
checkPayload(event(r,'begin_checkout'),50,'EUR',id);
r.submit();
r.classicSubmit(); // classic Woo hook plus native submit must not duplicate steps
const shipping=event(r,'add_shipping_info');
checkPayload(shipping,50,'EUR',id);
assert.equal(shipping.shipping_tier,'flat_rate:1 / Free shipping');
const payment=event(r,'add_payment_info');
checkPayload(payment,50,'EUR',id);
assert.equal(payment.payment_type,'Test card');

r=run('checkout',{payment:method('payment_method','test_card','Test card')});
r.submit();
assert.equal(r.events.filter(e=>e.name==='add_shipping_info').length,0,'No invented shipping for absent fields');
event(r,'add_payment_info');

r=run('other_property');
checkPayload(event(r,'begin_checkout'),50,'USD','G-FIXTURE002');

r=run('purchase');
const purchase=event(r,'purchase');
checkPayload(purchase,50,'EUR',id);
assert.equal(purchase.transaction_id,'FIXTURE-101');
assert.equal(purchase.tax,10.5);
assert.equal(purchase.shipping,5);
assert.equal(purchase.items[0].item_name,'Historical synthetic product');
assert.equal(purchase.items[0].discount,5);
assert.equal(r.events.some(e=>e.name==='begin_checkout'),false);
assert.equal(run('purchase',{storage:r.storage}).events.filter(e=>e.name==='purchase').length,0,'Confirmation reload in same session does not duplicate purchase');
assert.equal(run('failed').events.some(e=>e.name==='purchase'),false);
for(const scenario of ['no_consent','admin','disabled','legacy']){
    const blocked=run(scenario);
    assert.equal(blocked.script.trim(),'','Gated scenario must emit no script: '+scenario);
    assert.equal(blocked.events.length,0);
}
console.log('Insights isolated ecommerce event contract: OK (7 events, payloads, classic shipping, GA4 destination, consent and session deduplication; no live transmission).');
