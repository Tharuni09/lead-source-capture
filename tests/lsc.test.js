const assert = require('assert');
const L = require(__dirname + '/../assets/lsc.js');
// ad click
let t = L.touchFromPage('https://shop.com/lp?gclid=ABC&utm_source=google&utm_medium=cpc&utm_term=red+shoes&x=1#top','?gclid=ABC&utm_source=google&utm_medium=cpc&utm_term=red+shoes&x=1','https://www.google.com/');
assert.equal(t.gclid,'ABC'); assert.equal(t.utm_term,'red shoes'); assert.equal(t.x,undefined);
assert.equal(t.landing_page,'https://shop.com/lp?gclid=ABC&utm_source=google&utm_medium=cpc&utm_term=red+shoes&x=1');
assert.equal(t.referrer,'https://www.google.com/');
// internal nav = null
assert.equal(L.touchFromPage('https://shop.com/about','', 'https://shop.com/lp'), null);
// direct = null
assert.equal(L.touchFromPage('https://shop.com/','', ''), null);
// organic referral
t = L.touchFromPage('https://shop.com/','', 'https://www.bing.com/search?q=x'); assert.ok(t && !t.gclid);
// uppercase key & bad encoding
assert.deepEqual(L.parseQuery('?UTM_Source=fb&utm_campaign=%E0%A4%A'), {utm_source:'fb'});
// merge keeps first
const a={gclid:'1'}, b={msclkid:'2'};
let s=L.merge(null,a); s=L.merge(s,null); assert.deepEqual(s,{f:a,l:a});
s=L.merge(s,b); assert.deepEqual(s,{f:a,l:b});
// long value clipped
assert.equal(L.parseQuery('?utm_term='+'a'.repeat(1000)).utm_term.length,300);
console.log('js unit ok');
