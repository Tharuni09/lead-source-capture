const assert = require('assert');
const fs = require('fs');
const { JSDOM } = require('jsdom');
const src = fs.readFileSync(__dirname + '/../assets/lsc.js','utf8');
async function page(url, ref, cookie, html) {
  const dom = new JSDOM(`<body>${html||''}</body>`, Object.assign({ url, runScripts: "outside-only" }, ref ? {referrer: ref} : {}));
  if (cookie) dom.window.document.cookie = cookie;
  dom.window.eval('window.lscConfig={cookieDays:90,requireConsent:false};');
  dom.window.eval(src);
  await new Promise(r=>setTimeout(r,20));
  return dom;
}
const form = `<form id="f"><input name="email"><div class="gfield lsc-utm_campaign"><input id="camp" type="hidden" value=""></div><input name="gclid" id="g"><input class="lsc-first-landing_page" id="flp"></form>`;
(async()=>{
// 1. Ad landing
let d = await page('https://shop.com/lp?gclid=G1&utm_campaign=Spring', 'https://www.google.com/', null, form);
let doc = d.window.document;
assert.ok(doc.cookie.includes('lsc_touch='));
assert.equal(doc.querySelector('input[name=lsc_last]') && JSON.parse(doc.querySelector('input[name=lsc_last]').value).gclid, 'G1');
assert.equal(doc.getElementById('camp').value, 'Spring');
assert.equal(doc.getElementById('g').value, 'G1');
assert.equal(doc.getElementById('flp').value, 'https://shop.com/lp?gclid=G1&utm_campaign=Spring');
const cookie = doc.cookie;
// 2. Later visit, internal page, form added dynamically, values persist
d = await page('https://shop.com/contact', 'https://shop.com/lp', cookie, '');
doc = d.window.document;
const f2 = doc.createElement('form'); f2.innerHTML='<input name="x">'; doc.body.appendChild(f2);
await new Promise(r=>setTimeout(r,0));
f2.dispatchEvent(new d.window.Event('submit', {bubbles:true, cancelable:true}));
assert.equal(JSON.parse(f2.querySelector('[name=lsc_last]').value).gclid, 'G1');
// 3. New Microsoft click: last changes, first kept
d = await page('https://shop.com/?msclkid=M9', 'https://www.bing.com/', cookie, form);
doc = d.window.document;
assert.equal(JSON.parse(doc.querySelector('[name=lsc_last]').value).msclkid, 'M9');
assert.equal(JSON.parse(doc.querySelector('[name=lsc_first]').value).gclid, 'G1');
// 4. Direct visitor, nothing known: no inputs added, no cookie
d = await page('https://shop.com/', '', null, form);
assert.equal(d.window.document.querySelector('[name=lsc_last]'), null);
assert.equal(d.window.document.cookie, '');
// 5. Consent required: no cookie until consent, form still carries data
let dom = new JSDOM(`<body>${form}</body>`, { url:'https://shop.com/?gclid=C', runScripts:'outside-only' });
dom.window.eval('window.lscConfig={cookieDays:90,requireConsent:true};'); dom.window.eval(src); await new Promise(r=>setTimeout(r,20));
assert.equal(dom.window.document.cookie, '');
assert.equal(JSON.parse(dom.window.document.querySelector('[name=lsc_last]').value).gclid, 'C');
dom.window.LSC.consent(); assert.ok(dom.window.document.cookie.includes('lsc_touch='));
// 6. existing typed value not overwritten
d = await page('https://shop.com/?gclid=Z', '', null, '<form><input name="gclid" value="keep"></form>');
assert.equal(d.window.document.querySelector('[name=gclid]').value,'keep');
console.log('dom ok');
})().catch(e=>{console.error(e);process.exit(1)});
