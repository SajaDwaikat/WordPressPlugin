const {JSDOM}=require(process.env.JSDOM_PATH||'jsdom');const fs=require('fs');
const R='/home/claude/wordpressplugin/assets/js/';
const html=`<body><form class="sos-form" data-unsaved="x">
<div id="sos-preview" data-site="Zaytoon" data-url="http://x.local/pricing/" data-slug="pricing" data-live="1" data-fallback-title="Pricing" data-no-description="none" data-title-min="30" data-title-max="60" data-desc-min="70" data-desc-max="160" data-count="%s characters" data-short="s" data-good="g" data-long="l"><span class="sos-serp-name"></span><span class="sos-serp-url"></span><div class="sos-serp-title"></div><div class="sos-serp-desc"></div></div>
<input type="hidden" id="sos-live" value="1">
<div class="sos-field"><span id="sos_title-counter"></span><input id="sos_title" class="sos-input" data-initial="Old title" data-default="Pricing | Zaytoon" value="Old title"><p id="sos_title-warn" hidden data-text="%s chars"></p><p id="sos_title-empty" hidden></p><button type="button" class="sos-reset" data-target="sos_title" hidden></button><button type="button" class="sos-clear" data-target="sos_title"></button></div>
<div class="sos-field"><span id="sos_description-counter"></span><textarea id="sos_description" class="sos-input" data-initial="" data-default="Prices for cakes."></textarea><p id="sos_description-empty" hidden></p><button type="button" class="sos-reset" data-target="sos_description" hidden></button><button type="button" class="sos-clear" data-target="sos_description"></button></div>
<div class="sos-field"><input id="sos_slug" class="sos-input" data-initial="pricing" value="pricing"><bdi id="sos-fulladdr"></bdi><p id="sos_slug-warn" hidden></p></div>
<div class="sos-field"><input id="sos_canonical" class="sos-input" data-initial="" data-default="http://x.local/pricing/" value=""><button type="button" class="sos-clear" data-target="sos_canonical"></button></div>
<button id="sos-reset-all" type="button"></button><button id="sos-restore-all" type="button"></button><p id="sos-tools-msg" data-reset="filled" data-restore="restored"></p>
<div id="sos-confirm" hidden><div id="sos-confirm-slug" hidden><bdi id="sos-confirm-old"></bdi><bdi id="sos-confirm-new"></bdi></div><p id="sos-confirm-canon" hidden></p><button type="button" id="sos-confirm-yes"></button><button type="button" id="sos-confirm-no"></button></div>
</form></body>`;
const dom=new JSDOM(html,{runScripts:'outside-only'});const w=dom.window;
w.eval(fs.readFileSync(R+'form-preview.js','utf8'));w.eval(fs.readFileSync(R+'form-page.js','utf8'));
const d=w.document,$=i=>d.getElementById(i);let ok=true;const t=(n,c)=>{console.log((c?'PASS ':'FAIL ')+n);ok=ok&&c};
$('sos_title').parentNode.querySelector('.sos-clear').click();
t('field reset fills title default',$('sos_title').value==='Pricing | Zaytoon');
t('restore button shown',!$('sos_title').parentNode.querySelector('.sos-reset').hidden);
$('sos-restore-all').click();t('restore all brings back old title',$('sos_title').value==='Old title');
$('sos-reset-all').click();
t('reset all fills title',$('sos_title').value==='Pricing | Zaytoon');
t('reset all fills description',$('sos_description').value==='Prices for cakes.');
t('reset all fills canonical',$('sos_canonical').value==='http://x.local/pricing/');
t('slug untouched',$('sos_slug').value==='pricing');
t('message shown',$('sos-tools-msg').textContent==='filled');
t('preview follows',d.querySelector('.sos-serp-title').textContent==='Pricing | Zaytoon');
$('sos_slug').value='prices';$('sos_slug').dispatchEvent(new w.Event('input'));
t('full address updates',$('sos-fulladdr').textContent==='http://x.local/prices/');
t('slug warning visible',!$('sos_slug-warn').hidden);
let ev=new w.Event('submit',{cancelable:true,bubbles:true});d.querySelector('form').dispatchEvent(ev);
t('submit blocked, dialog open',ev.defaultPrevented&&!$('sos-confirm').hidden);
t('dialog shows old/new',$('sos-confirm-old').textContent.includes('pricing')&&$('sos-confirm-new').textContent.includes('prices'));
$('sos-confirm-no').click();t('go back closes dialog',$('sos-confirm').hidden);
$('sos_title').value='x'.repeat(70);$('sos_title').dispatchEvent(new w.Event('input'));t('long title warning',!$('sos_title-warn').hidden);
process.exit(ok?0:1);
