// Run from any directory: node tests/JavaScript/confirmation-review.cjs
// Simulates DOM/Bootstrap event order and form submission; does not run Laravel.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const source = read('public/js/frontend/confirm.js');
let passes = 0;
function test(name, fn) { fn(); passes++; console.log('PASS '+name); }
function harness() {
    const tasks = [], records = [], nodes = new Map(), instances = new Map();
    class Event {
        constructor(type, options={}) { this.type=type; this.cancelable=options.cancelable!==false; this.defaultPrevented=false; this.stopped=false; }
        preventDefault(){if(this.cancelable)this.defaultPrevented=true;}
        stopImmediatePropagation(){this.stopped=true;}
    }
    class Node {
        constructor(id='') {
            this.id=id;this.listeners=new Map();this.dataset={};this.children=[];this.textContent='';this.className='';this.disabled=false;this.isConnected=true;this.focused=false;
            const classes=new Set();this.classList={contains:c=>classes.has(c),toggle:(c,on)=>{if(on===undefined)on=!classes.has(c);if(on)classes.add(c);else classes.delete(c);return on;}};
        }
        addEventListener(type,fn,options){const list=this.listeners.get(type)||[];list.push({fn,once:!!options?.once});this.listeners.set(type,list);}
        dispatchEvent(event){if(!event.target)event.target=this;for(const listener of [...this.listeners.get(event.type)||[]]){if(listener.once)this.listeners.set(event.type,this.listeners.get(event.type).filter(x=>x!==listener));listener.fn(event);if(event.stopped)break;}return !event.defaultPrevented;}
        append(...items){this.children.push(...items);}
        replaceChildren(){this.children=[];}
        focus(){this.focused=true;}
        click(){if(!this.disabled)this.dispatchEvent(new Event('click'));}
    }
    const node=id=>{if(!nodes.has(id))nodes.set(id,new Node(id));return nodes.get(id);};
    const document=new Node('document');document.getElementById=node;document.createElement=tag=>new Node(tag);
    const box=node('confirmModal'),manager=node('addPaymentType'),ok=node('cfmOk'),cancel=node('cfmCancel');
    const window=new Node('window');let nativePrompts=0;
    window.confirm=()=>{nativePrompts++;throw Error('native confirmation not expected');};
    const modal = el=> {
        if(!instances.has(el))instances.set(el,{transitioning:false,show(){
            if(this.transitioning||el.classList.contains('show'))return;
            this.transitioning=true;el.classList.toggle('show',true);
            tasks.push(()=>{this.transitioning=false;el.dispatchEvent(new Event('shown.bs.modal'));});
        },hide(){
            if(this.transitioning||!el.classList.contains('show'))return;
            if(!el.dispatchEvent(new Event('hide.bs.modal')))return;
            this.transitioning=true;el.classList.toggle('show',false);
            tasks.push(()=>{this.transitioning=false;el.dispatchEvent(new Event('hidden.bs.modal'));});
        }});
        return instances.get(el);
    };
    cancel.addEventListener('click',()=>modal(box).hide());
    const context={document,window,bootstrap:{Modal:{getOrCreateInstance:modal}},Event,queueMicrotask:fn=>tasks.push(fn)};
    vm.runInNewContext(source,context);
    const drain=()=>{let count=0;while(tasks.length){assert.ok(count++<100,'infinite transition');tasks.shift()();}};
    function form(id,review='static',fields={},options={}){
        const f=new Node(id);f.dataset=review?{review,reviewTitle:options.title||'Review '+id,reviewMessage:options.message||'Confirm '+id,reviewOk:options.ok||'Confirm'}:{};
        const button=new Node(id+'Btn');button.form=f;f.button=button;f.valid=true;f.targetSubmits=0;f.preflights=0;f.fields=fields;
        f.elements={namedItem:name=>fields[name]};f.reportValidity=()=>f.valid;
        f.closest=selector=>selector==='.modal.show'&&options.parent?.classList.contains('show')?options.parent:null;
        f.addEventListener('review:prepare',e=>{f.preflights++;if(f.invalidPreflight)e.preventDefault();});
        f.addEventListener('submit',e=>{if(f.invalidOnSubmit)e.preventDefault();else if(!e.defaultPrevented)f.targetSubmits++;});
        f.requestSubmit=(submitter=button)=>{if(!f.valid)return;const e=new Event('submit');e.target=f;e.submitter=submitter;
            // Window capture (unsaved-changes) -> document capture -> normal form handlers.
            window.dispatchEvent(e);if(!e.stopped)document.dispatchEvent(e);if(!e.stopped)f.dispatchEvent(e);
            if(!e.defaultPrevented)records.push({id,fields:{...fields},submitter});return e;};
        f.submit=()=>records.push({id,direct:true});return f;
    }
    const details=()=>node('cfmReview').children.map(n=>n.textContent);
    const open=f=>{f.requestSubmit();drain();assert.ok(box.classList.contains('show'));assert.equal(ok.disabled,false);};
    const close=()=>{cancel.click();drain();assert.equal(box.classList.contains('show'),false);};
    const confirm=()=>{ok.click();ok.click();drain();};
    return {node,document,window,box,manager,ok,cancel,modal,drain,form,records,details,open,close,confirm,context,nativePrompts:()=>nativePrompts};
}
const val=value=>({value:String(value)});
const select=(value,label)=>({value,selectedOptions:[{textContent:label}]});
for(const [id,message] of [['stock','Approve +5 pieces for T-shirt?'],['event-on','Turn on December Sale?'],['event-off','Turn off December Sale?'],['discount-hide','Hide Student Discount?'],['discount-show','Show Student Discount?']]){
    test(id+' review, cancel, single confirm and duplicate prevention',()=>{
        const h=harness(),f=h.form(id,'static',{}, {message});h.open(f);assert.equal(h.node('cfmText').textContent,message);assert.equal(f.targetSubmits,0);h.close();assert.equal(h.records.length,0);assert.equal(f.button.focused,true);
        h.open(f);h.confirm();assert.equal(f.targetSubmits,1);assert.equal(h.records.length,1);assert.equal(h.records[0].submitter,f.button);f.requestSubmit();h.drain();assert.equal(h.records.length,1);
    });
}
for(const id of ['archive','restore']) test('payment '+id+' modal handoff, dismiss and retry',()=>{
    const h=harness();h.manager.dataset.tab=id;h.modal(h.manager).show();h.drain();const f=h.form(id,'static',{draft:val('Maya')},{parent:h.manager});h.open(f);assert.equal(h.manager.classList.contains('show'),false);assert.equal(h.records.length,0);
    h.modal(h.box).hide();h.drain();assert.equal(h.manager.classList.contains('show'),true);assert.equal(h.manager.dataset.tab,id);assert.equal(f.fields.draft.value,'Maya');assert.equal(f.button.focused,true);assert.equal(h.records.length,0);h.open(f);h.confirm();assert.equal(h.records.length,1);assert.equal(h.nativePrompts(),0);
});
test('payment manager fast click during fade-in waits for shown before hiding',()=>{
    const h=harness(),f=h.form('archive','static',{}, {parent:h.manager});h.modal(h.manager).show();f.requestSubmit();h.drain();assert.equal(h.manager.classList.contains('show'),false);assert.equal(h.box.classList.contains('show'),true);h.close();assert.equal(h.manager.classList.contains('show'),true);
});
test('payment manager flash reopen still uses Bootstrap on load',()=>{
    const h=harness();h.manager.dataset.reopen='true';vm.runInNewContext(read('public/js/frontend/payment-types.js'),h.context);h.window.dispatchEvent(new h.context.Event('load'));h.drain();assert.equal(h.manager.classList.contains('show'),true);
});
test('exchange shows amounts, preserves numeric reference and calls original submit handler only on confirm',()=>{
    const h=harness();h.node('returnCredit').textContent='₱450.00';h.node('replacementValue').textContent='₱500.00';h.node('topUpAmount').textContent='₱50.00';const f=h.form('exchange','exchange',{reference:val('0012345678')});h.open(f);assert.deepEqual(h.details(),['Return credit','₱450.00','Replacement total','₱500.00','Additional payment','₱50.00']);h.close();assert.equal(f.targetSubmits,0);assert.equal(f.fields.reference.value,'0012345678');h.open(f);h.confirm();assert.equal(f.targetSubmits,1);assert.equal(h.records.length,1);
});
test('exchange invalid preflight prevents review, no network submit',()=>{const h=harness(),f=h.form('exchange','exchange');f.invalidPreflight=true;f.requestSubmit();h.drain();assert.equal(f.preflights,1);assert.equal(h.box.classList.contains('show'),false);assert.equal(h.records.length,0);});
test('exchange downstream validation prevents confirmed invalid submission and permits retry',()=>{const h=harness(),f=h.form('exchange','exchange');h.open(f);f.invalidOnSubmit=true;h.confirm();assert.equal(h.records.length,0);f.invalidOnSubmit=false;h.open(f);h.confirm();assert.equal(h.records.length,1);});
test('damage report uses selected existing product, quantity, reason and stock action',()=>{const h=harness(),f=h.form('damage','damage',{product_id:select('7','Black T-shirt'),quantity:val(3),reason:select('Torn','Torn / Ripped'),stock_action:select('deduct','Deduct from stock')});h.open(f);assert.deepEqual(h.details(),['Product','Black T-shirt','Quantity','3 pieces','Reason','Torn / Ripped','Stock action','Deduct from stock']);h.close();assert.equal(h.records.length,0);h.open(f);h.confirm();assert.equal(h.records.length,1);});
test('damage report new item and Other reason correctly override hidden values',()=>{const h=harness(),f=h.form('damage','damage',{product_id:select('7','Old shirt'),new_product_name:val('New blouse'),quantity:val(2),reason:select('Other','Other'),custom_reason:val('Broken zipper'),stock_action:select('log_only','Log as defect only')});h.node('isNewProduct').checked=true;h.open(f);assert.deepEqual(h.details(),['Product','New blouse','Quantity','2 pieces','Reason','Broken zipper','Stock action','Log as defect only']);h.confirm();assert.equal(h.records.length,1);});
test('staff product summary uses textContent, category, quantity, decimal price and preserves form/file on cancel',()=>{const h=harness(),f=h.form('product','product',{p_name:val('<b>Shirt</b>'),category_id:select('2','Clothing'),p_quantity:val(4),selling_price:val('100.5'),image:{files:['photo.png']}});h.open(f);assert.deepEqual(h.details(),['Product','<b>Shirt</b>','Category','Clothing','Starting quantity','4 pieces','Suggested selling price','₱100.50']);assert.ok(h.node('cfmReview').children.every(n=>n.children.length===0));h.close();assert.equal(f.fields.p_name.value,'<b>Shirt</b>');assert.deepEqual(f.fields.image.files,['photo.png']);h.open(f);h.confirm();assert.equal(h.records.length,1);});
test('native form validity prevents opening and rechecks before confirm',()=>{const h=harness(),f=h.form('product','product');f.valid=false;f.requestSubmit();h.drain();assert.equal(h.box.classList.contains('show'),false);f.valid=true;h.open(f);f.valid=false;h.confirm();assert.equal(h.records.length,0);});
test('previous data-confirm archive handler still cancels and submits after confirmation',()=>{const h=harness(),f=h.form('legacy',null);f.dataset.confirm='Archive old product?';f.dataset.confirmOk='Archive';h.open(f);assert.equal(h.node('cfmReview').classList.contains('d-none'),true);h.close();assert.equal(h.records.length,0);h.open(f);h.confirm();assert.equal(h.records.length,1);assert.equal(h.records[0].direct,true);});
test('ordinary forms and appAlert retain their established behavior',()=>{const h=harness(),f=h.form('plain',null);f.requestSubmit();h.drain();assert.equal(h.records.length,1);assert.equal(h.box.classList.contains('show'),false);h.window.appAlert('Notice','Saved');h.drain();assert.equal(h.node('cfmTitle').textContent,'Saved');assert.equal(h.cancel.classList.contains('d-none'),true);h.confirm();assert.equal(h.records.length,1);});
test('upstream unsaved-change cancellation does not open second review or submit',()=>{const h=harness(),f=h.form('product','product');h.window.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation();});f.requestSubmit();h.drain();assert.equal(h.records.length,0);assert.equal(h.box.classList.contains('show'),false);});
test('back/forward restoration allows fresh review after successful submission',()=>{const h=harness(),f=h.form('stock');h.open(f);h.confirm();const e=new h.context.Event('pageshow');e.persisted=true;h.window.dispatchEvent(e);h.open(f);h.confirm();assert.equal(h.records.length,2);});
test('all seven action types are wired to shared review and staff-only product creation is retained',()=>{
    const targets=[['partials/payment-types-modal','payment-types.archive','static'],['partials/payment-types-modal','payment-types.restore','static'],['stock-requests/index','stock-requests.approve','static'],['events/index','events.toggle','static'],['discounts/index','discounts.toggle','static'],['exchange/index','exchange.store','exchange'],['damaged/index','damaged.store','damage'],['products/form','products.store','product']];
    for(const [view,route,type] of targets){const s=read('resources/views/'+view+'.blade.php');assert.ok(s.includes("route('"+route+"'"));assert.ok(s.includes('data-review="'+type+'"'));}
    assert.match(read('resources/views/products/form.blade.php'),/@if \(!\$isAdmin && !\$product->exists\) data-review="product"/);
    assert.match(read('resources/js/exchange-grid.js'),/form.addEventListener\('review:prepare', event => \{ update\(\); if \(\$\('submitBtn'\).disabled\) event.preventDefault\(\); \}\);/);
    assert.ok(!read('public/js/frontend/payment-types.js').includes('window.confirm'));
    assert.ok(read('resources/views/partials/payment-types-modal.blade.php').includes('@disabled($currentPaymentTypes->count() <= 1)'));
});
test('legacy confirmation uses action title, validates again, and blocks repeat submissions',()=>{
    const h=harness(),f=h.form('archive-once',null);f.dataset.confirm='Archive this record?';f.dataset.confirmOk='Archive';
    h.open(f);assert.equal(h.node('cfmTitle').textContent,'Archive?');f.valid=false;h.confirm();assert.equal(h.records.length,0);
    f.valid=true;h.open(f);h.confirm();assert.equal(h.records.length,1);f.requestSubmit();h.drain();assert.equal(h.records.length,1);assert.equal(h.box.classList.contains('show'),false);
});
test('restoring a record has a restore label and success action style',()=>{
    const h=harness(),f=h.form('restore',null);f.dataset.confirm='Restore as inactive?';f.dataset.confirmOk='Restore';
    h.open(f);assert.equal(h.node('cfmTitle').textContent,'Restore?');assert.ok(h.ok.className.includes('btn-success'));h.close();assert.equal(h.records.length,0);
});
console.log(`${passes} confirmation regression scenarios passed`);
