// Generate fixtures with vies-eu.php --preview; Chrome must expose local CDP on port 9222.
import {writeFile} from 'node:fs/promises';
const fixture = new URL('../../../artifacts/fic-checkout-0.10.0/checkout.html', import.meta.url);
const tab = await (await fetch('http://127.0.0.1:9222/json/new?about:blank', {method:'PUT'})).json();
const socket = new WebSocket(tab.webSocketDebuggerUrl);
await new Promise(resolve => socket.addEventListener('open', resolve, {once:true}));
let id=0, checks=0;
const pending=new Map(), errors=[];
socket.addEventListener('message', event => {
    const value=JSON.parse(event.data);
    if(value.method==='Runtime.exceptionThrown') errors.push(JSON.stringify(value.params));
    if(!pending.has(value.id)) return;
    const entry=pending.get(value.id); pending.delete(value.id);
    if(value.error) entry.reject(new Error(JSON.stringify(value.error))); else entry.resolve(value.result);
});
const call=(method,params={})=>new Promise((resolve,reject)=>{ const next=++id; pending.set(next,{resolve,reject}); socket.send(JSON.stringify({id:next,method,params})); });
async function evaluate(expression) {
    const r=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
    if(r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails));
    return r.result.value;
}
function check(value,description) { if(!value) throw new Error(description); checks++; }
async function navigate(width) {
    await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:false});
    await call('Page.navigate',{url:fixture.href});
    for(let n=0;n<40;n++) {
        if(await evaluate('document.readyState === "complete" && !!document.querySelector("[data-fic-billing]")')) return;
        await new Promise(r=>setTimeout(r,50));
    }
    throw new Error('Fixture did not load');
}
const set=(id,value)=>evaluate(`document.getElementById(${JSON.stringify(id)}).value=${JSON.stringify(value)};document.getElementById(${JSON.stringify(id)}).dispatchEvent(new Event('change',{bubbles:true}));true`);
try {
    await call('Runtime.enable'); await call('Page.enable');
    for(const width of [1280,768,390,320]) {
        await navigate(width);
        check(await evaluate('document.documentElement.scrollWidth <= innerWidth'),'No horizontal overflow at '+width);
        check(await evaluate('document.querySelector(".fic-tax-summary").textContent.includes("100,00") && !document.querySelector(".fic-tax-summary").textContent.includes("122,00")'),'Verified EU price at '+width);
        check(await evaluate('!document.querySelector("[data-fic-eu-quote]").hidden && !document.querySelector("[data-fic-eu-declaration]").hidden'),'Verified quote and professional declaration visible');
        check(await evaluate('document.querySelector("#fic-tax_code").disabled && !document.querySelector("#fic-province").required && !document.querySelector("#fic-zip").required'),'No Italian requirements for EU');
        check(await evaluate('document.querySelector("form").checkValidity()'),'Verified EU form can be submitted');
        if(width===390 || width===1280) {
            const {data}=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
            await writeFile(new URL(width===390?'checkout-mobile.png':'checkout-desktop.png',fixture),Buffer.from(data,'base64'));
        }
        await set('fic-company','Changed Company');
        check(await evaluate('document.querySelector("[name=fic_eu_quote]").value === "" && document.querySelector("[data-fic-eu-quote]").hidden'),'Identity change invalidates token and hides stale quote');
        await set('fic-type','private');
        check(await evaluate('document.querySelector("[data-fic-details]").hidden && !document.querySelector("[data-fic-assisted]").hidden'),'EU private uses assisted path');
        await set('fic-type','business'); await set('fic-country','CH');
        check(await evaluate('document.querySelector("[data-fic-details]").hidden'),'Non-EU business uses assisted path');
        await set('fic-country','IT');
        check(await evaluate('!document.querySelector("#fic-vat_number").disabled && !document.querySelector("#fic-tax_code").disabled && document.querySelector("#fic-province").required'),'Italian business requirements restored');
        await set('fic-type','private');
        check(await evaluate('document.querySelector("#fic-tax_code").required && !document.querySelector("#fic-first_name").disabled && document.querySelector("#fic-vat_number").disabled'),'Italian private requirements restored');
        await set('fic-country','IE'); await set('fic-type','business');
        check(await evaluate('!document.querySelector("[data-fic-details]").hidden && !document.querySelector("[data-fic-eu-declaration]").hidden'),'Back to EU business enables the professional route');
        check(await evaluate('new FormData(document.querySelector("form")).get("fic_billing[country]") === "IE"'),'EU country posted');
    }
    await call('Emulation.setScriptExecutionDisabled',{value:true}); await navigate(390);
    check(await evaluate('document.querySelector(".fic-tax-summary").textContent.includes("100,00")'),'Gross prices rendered without JavaScript');
    check(await evaluate('!document.querySelector("[data-fic-eu-declaration]").hidden && document.querySelector("form").checkValidity()'),'Verified EU form remains usable without JavaScript');
    check(errors.length===0,'No browser runtime errors: '+errors.join(', '));
    console.log(`PASS: ${checks} VIES checkout browser checks, desktop/mobile and no-JS fixture. No real payments or documents.`);
} finally {
    await call('Page.close'); socket.close();
}
