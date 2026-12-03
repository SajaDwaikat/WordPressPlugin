// Run: JSDOM_PATH=/tmp/jsd/node_modules/jsdom node tests/bulk-editor-test.js
const {JSDOM}=require(process.env.JSDOM_PATH||'jsdom');const fs=require('fs');
const R=__dirname+'/../assets/js/';
const row=(id,title,desc)=>`<tr data-id="${id}"><th><span class="sos-changed-tag" hidden></span></th>
<td><input class="sos-bulk-title" data-initial="${title}" value="${title}"><p class="sos-bulk-count" data-for="title" data-min="30" data-max="60"></p></td>
<td><textarea class="sos-bulk-desc" data-initial="${desc}">${desc}</textarea><p class="sos-bulk-count" data-for="description" data-min="70" data-max="160"></p></td></tr>`;
const html=`<body><span data-pending-for="en" hidden></span><span data-pending-for="ar" hidden></span>
<table class="sos-bulk-table" data-t-empty="Empty" data-t-short="Too short" data-t-good="Good length" data-t-long="Too long"><tbody>${row(1,'Home','')}${row(2,'About us | Family bakers in Ramallah | Zaytoon','x')}</tbody></table>
<form id="sos-bulk-save" hidden data-langs='{"en":"English","ar":"العربية"}' data-one="1 unsaved change" data-many="%s unsaved changes" data-save-one="Save 1 change" data-save-many="Save %s changes" data-leave="x">
<input type="hidden" name="sos_lang" value="en"><input type="hidden" id="sos-bulk-changes"><strong id="sos-bulk-count"></strong><span id="sos-bulk-split"></span>
<button type="button" id="sos-bulk-discard"></button><button type="submit" id="sos-bulk-submit"></button></form></body>`;
function boot(store){
  const dom=new JSDOM(html,{runScripts:'outside-only',url:'http://x.local/'});const w=dom.window;
  for(const k in store) w.sessionStorage.setItem(k,store[k]);
  w.eval(fs.readFileSync(R+'bulk-editor.js','utf8'));return w;
}
let ok=true;const t=(n,c)=>{console.log((c?'PASS ':'FAIL ')+n);ok=ok&&c};
let w=boot({});let d=w.document;const $=i=>d.getElementById(i);
const inp=(el,v)=>{el.value=v;el.dispatchEvent(new w.Event('input',{bubbles:true}));};
const titles=d.querySelectorAll('.sos-bulk-title'),descs=d.querySelectorAll('.sos-bulk-desc');
t('bar hidden with no changes',$('sos-bulk-save').hidden);
t('counter on load (4 chars, too short)',d.querySelectorAll('.sos-bulk-count')[0].textContent==='4 / 60 · Too short');
inp(titles[0],'Home - Zaytoon Bakery in Ramallah, fresh bread');
t('counter updates while typing (good length)',/· Good length$/.test(d.querySelectorAll('.sos-bulk-count')[0].textContent)&&d.querySelectorAll('.sos-bulk-count')[0].className.includes('sos-state-good'));
t('bar shows 1 change',!$('sos-bulk-save').hidden&&$('sos-bulk-count').textContent==='1 unsaved change'&&$('sos-bulk-submit').textContent==='Save 1 change');
t('row marked changed',d.querySelector('tr[data-id="1"]').classList.contains('is-changed')&&!d.querySelector('tr[data-id="1"] .sos-changed-tag').hidden);
t('tab badge for english',d.querySelector('[data-pending-for="en"]').textContent==='1'&&!d.querySelector('[data-pending-for="en"]').hidden);
inp(titles[1],'x'.repeat(70));
t('too long is flagged',d.querySelectorAll('.sos-bulk-count')[2].className.includes('sos-state-too_long'));
t('2 changes, split by language',$('sos-bulk-count').textContent==='2 unsaved changes'&&$('sos-bulk-split').textContent.includes('English 2'));
inp(titles[1],'About us | Family bakers in Ramallah | Zaytoon');
t('typing the original back removes the change',$('sos-bulk-count').textContent==='1 unsaved change');
const saved=w.sessionStorage.getItem('sosBulkChanges');
w=boot({sosBulkChanges:saved});d=w.document;
t('changes survive a page load (language switch)',d.querySelector('tr[data-id="1"] .sos-bulk-title').value.startsWith('Home - Zaytoon')&&!d.getElementById('sos-bulk-save').hidden);
// A change made in Arabic is kept and counted under Arabic.
w=boot({sosBulkChanges:JSON.stringify({99:{title:'a',description:'b',lang:'ar'},1:{title:'T',description:'',lang:'en'}})});d=w.document;
t('per-language badges',d.querySelector('[data-pending-for="ar"]').textContent==='1'&&d.querySelector('[data-pending-for="en"]').textContent==='1');
let sent='';d.getElementById('sos-bulk-save').addEventListener('submit',e=>{sent=d.getElementById('sos-bulk-changes').value;e.preventDefault();});
d.getElementById('sos-bulk-submit').click();
const o=JSON.parse(sent);
t('submit sends every change with only title and description',o['99'].title==='a'&&o['1'].title==='T'&&!('lang' in o['1']));
d.getElementById('sos-bulk-discard').click();
t('discard clears everything and restores the boxes',d.getElementById('sos-bulk-save').hidden&&d.querySelector('tr[data-id="1"] .sos-bulk-title').value==='Home'&&w.sessionStorage.getItem('sosBulkChanges')==='{}');
process.exit(ok?0:1);
