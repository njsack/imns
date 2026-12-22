/* Reader-side behavior: collapsing boxes, quick reply, code colors, previews. */
{
const all=(s,f)=>document.querySelectorAll(s).forEach(f),$=i=>document.getElementById(i);
let shut=[];try{shut=JSON.parse(localStorage.getItem('imns-shut'))||[]}catch{}
const cp=!!document.querySelector('.cp');
all('.box>.cat',c=>{
  const box=c.parentNode;if(box.tagName=='FORM'||box.matches('article,.inpoll')&&cp)return;
  const b=document.createElement('button');b.className='min';b.type='button';const name=c.textContent.trim(),id=box.id;
  const set=o=>{b.textContent=o?'\u2212':'+';b.setAttribute('aria-expanded',o);b.setAttribute('aria-label',(o?'Collapse ':'Expand ')+name);[...box.children].forEach(x=>{if(x!=c)x.hidden=!o})};
  b.onclick=()=>{const o=b.textContent=='+';set(o);if(id&&!id.startsWith('post')){shut=shut.filter(x=>x!=id);if(!o)shut.push(id);try{localStorage.setItem('imns-shut',JSON.stringify(shut))}catch{}}};
  c.append(b);set(!shut.includes(id)||location.hash=='#'+id);
});
const colors=root=>root.querySelectorAll('pre code[class^=language-]').forEach(c=>{
  if(window.hljs&&c.className!='language-plaintext'&&!c.dataset.highlighted)hljs.highlightElement(c);
  const w=c.closest('.codew');if(!w||w.querySelector('.copy'))return;
  const b=document.createElement('button');b.type='button';b.className='copy';b.textContent='Copy';b.onclick=()=>copy(c.textContent,b);w.append(b);
});
function copy(t,b){const old=b.textContent,done=m=>{b.textContent=m;setTimeout(()=>b.textContent=old,1500)};
  if(navigator.clipboard)navigator.clipboard.writeText(t).then(()=>done('Copied'),()=>done('Copy failed'));
  else{const a=document.createElement('textarea');a.value=t;document.body.append(a);a.select();done(document.execCommand('copy')?'Copied':'Copy failed');a.remove()}}
window.imns={colors,copy};
colors(document);
all('[data-pv]',b=>{const r=b.closest('tr').nextElementSibling;b.onclick=()=>{r.hidden=!r.hidden;b.setAttribute('aria-expanded',!r.hidden)}});
// Hosted captchas: match the page's light or dark mode, then load the provider's script
all('.captcha[data-src]',c=>{
  const t=document.documentElement.dataset.theme,dark=t?t=='dark':matchMedia('(prefers-color-scheme: dark)').matches;
  c.firstElementChild.dataset.theme=dark?'dark':'light';
  const s=document.createElement('script');s.src=c.dataset.src;s.async=true;document.head.append(s)});
all('[data-newcap]',b=>b.onclick=()=>{const i=b.parentNode.querySelector('img');i.src=i.src.replace(/\?.*/,'')+'?r='+Math.random();$('cap').value='';$('cap').focus()});
const m=$('msg');
if(m){
  all('[data-quote]',b=>b.addEventListener('click',e=>{
    if(b.tagName=='A'&&b.closest('article')&&!b.closest('article').nextElementSibling?.matches('#comments,.pn'))return; // another post's form: follow the link
    e.preventDefault();m.value+=(m.value&&!m.value.endsWith('\n')?'\n':'')+`[quote=${b.dataset.who.replace(/[\[\]]/g,'')}]${b.dataset.text}[/quote]\n`;m.focus();m.selectionStart=m.value.length;$('reply').scrollIntoView({block:'center'})}));
  $('bar').onclick=e=>{const b=e.target.closest('[data-t]');if(!b)return;
    const t=b.dataset.t,s=m.selectionStart,x=m.value.slice(s,m.selectionEnd);let o=`[${t}]`;
    if(t=='code')o=`[code=${$('clang').value}]\n`;
    if(t=='url'){const u=/^https?:\S+$/.test(x)?x:'https://';o=`[url=${u}]`}
    m.setRangeText(o+x+(t=='code'?'\n':'')+`[/${t}]`);m.focus();m.selectionStart=m.selectionEnd=t=='url'&&!x?s+o.length-1:s+o.length+x.length};
}
}
