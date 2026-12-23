/* Control panel helpers */
{
const all=(s,f)=>document.querySelectorAll(s).forEach(f);
all('[data-sure]',b=>b.addEventListener('click',e=>{if(!confirm(b.dataset.sure))e.preventDefault();else b.form.noValidate=true}));
all('[data-copy]',b=>b.onclick=()=>imns.copy(new URL(b.dataset.copy,location.href).href,b));
all('[data-copytext]',b=>b.onclick=()=>imns.copy(document.getElementById(b.dataset.copytext).textContent,b));
all('[data-qr]',d=>{const q=qrcode(0,'M');q.addData(d.dataset.qr);q.make();d.innerHTML=q.createSvgTag({cellSize:4,margin:12,scalable:true})});
all('[data-all]',b=>b.onchange=()=>b.form.querySelectorAll('[name="id[]"]').forEach(x=>x.checked=b.checked));
all('[data-addopt]',b=>b.onclick=()=>{const d=document.createElement('div');d.innerHTML='<input name="opt[]" maxlength="120" aria-label="New option" placeholder="New option">';document.getElementById('f_opts').append(d);d.firstChild.focus()});
const a=document.getElementById('f_avatar');if(a)a.onchange=()=>{if(a.files.length)document.querySelector('[name=avatar_type][value=upload]').checked=true};
/* Menu bar editor: reorder rows and show the result above them. */
const me=document.getElementById('menued'),bar=document.getElementById('navpv');
if(me&&bar){
  const rowsOf=()=>[...me.children],inp=(r,k)=>r.querySelector(`[name$="[${k}]"]`);
  const draw=()=>{bar.replaceChildren(...rowsOf().filter(r=>inp(r,'label').value.trim()&&!inp(r,'del').checked).sort((a,b)=>inp(a,'pos').value-inp(b,'pos').value).map(r=>{const a=document.createElement('a');a.textContent=inp(r,'label').value;return a}));rowsOf().forEach(r=>r.classList.toggle('gone',inp(r,'del').checked))};
  draw();
  const number=()=>rowsOf().forEach((r,i)=>inp(r,'pos').value=i+1);
  me.addEventListener('input',draw);
  me.addEventListener('change',e=>{if(e.target.name.endsWith('[pos]')){rowsOf().sort((a,b)=>inp(a,'pos').value-inp(b,'pos').value).forEach(r=>me.append(r));number();draw()}});
  me.addEventListener('click',e=>{const b=e.target.closest('[data-mv]');if(!b)return;const r=b.closest('.mrow');if(b.dataset.mv<0)r.previousElementSibling?.before(r);else r.nextElementSibling?.after(r);number();draw();b.focus()});
  let n=me.children.length;
  all('[data-addlink]',b=>b.onclick=()=>{const r=me.lastElementChild.cloneNode(true);r.classList.remove('gone');r.querySelectorAll('p').forEach(x=>x.remove());r.querySelectorAll('input').forEach(i=>{i.name=i.name.replace(/\d+/,n);i.type=='checkbox'?i.checked=false:i.value=''});n++;me.append(r);number();inp(r,'label').placeholder='New link';inp(r,'label').focus()});
}
/* Sidebar page: reorder rows. The numbers are what gets saved. */
const wo=document.getElementById('worder');
if(wo){
  const p=r=>r.querySelector('[name$="[pos]"]'),num=()=>[...wo.children].forEach((r,i)=>p(r).value=i+1);
  wo.addEventListener('click',e=>{const b=e.target.closest('[data-up],[data-down]');if(!b)return;const r=b.closest('.wrow');if('up' in b.dataset)r.previousElementSibling?.before(r);else r.nextElementSibling?.after(r);num();b.focus()});
  wo.addEventListener('change',e=>{const r=e.target.closest('.wrow');if('on' in e.target.dataset)r.classList.toggle('gone',!e.target.checked);else{[...wo.children].sort((a,b)=>p(a).value-p(b).value).forEach(x=>wo.append(x));num()}});
}
/* Email page: show only what the chosen way of sending needs, and fill in a provider's settings. */
const mm=document.getElementById('f_mail_mode'),pr=document.getElementById('f_smtp_provider');
if(mm&&pr){
  const el=k=>document.getElementById('f_'+k),row=k=>el(k).closest('.f'),keys=['host','port','secure','user'],P=JSON.parse(pr.dataset.presets),hint=document.getElementById('phint'),pass=el('smtp_pass');
  const was={p:pr.value,ph:pass.placeholder};keys.forEach(k=>was[k]=el('smtp_'+k).value);
  const show=()=>{['smtp_provider','smtp_pass',...keys.map(k=>'smtp_'+k)].forEach(k=>row(k).hidden=mm.value!='smtp');row('mail_from').hidden=mm.value=='off'};
  const moved=()=>pass.placeholder=el('smtp_host').value==was.host?was.ph:'Not set';
  pr.onchange=()=>{const p=P[pr.value],v=pr.value==was.p&&was.host?was:p;hint.textContent=p.hint;if(v.host)keys.forEach(k=>el('smtp_'+k).value=v[k]);moved()};
  mm.onchange=show;el('smtp_host').oninput=moved;show();
}
}
