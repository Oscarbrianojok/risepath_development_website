'use strict';
const $=s=>document.querySelector(s);
const {portraits,fields,values,preview,token,version}=JSON.parse($('#state').textContent);
const frame=$('iframe'),kind=$('#kind'),field=$('#field'),controls=$('#controls');
const changes={};
let dirty=false,busy=false,doc;
const value=k=>changes[k]??values[k]??fields[k][2];
const source=v=>v.startsWith('photo.php?id=')?'admin.php?view=studio&photo='+v.split('=')[1]:v;
function status(s,error=false){$('#status').textContent=s;$('#status').classList.toggle('error',error)}
function find(k){return doc.querySelector('[data-field="'+k+'"],[data-section="'+k+'"],[data-link="'+k+'"]')}
function update(k,v){
  changes[k]=v;dirty=true;status('Unsaved changes');
  const type=fields[k][0],el=find(k);
  if(type==='color')doc.documentElement.style.setProperty('--'+k.split(':').pop(),v);
  if(type==='image'){
    el.hidden=!v;
    if(v)el.src=source(v);else el.removeAttribute('src');
    if(v)el.scrollIntoView({block:'center'});
  }
  if(type==='text')el.textContent=v||'';
  if(type==='section')el.style.setProperty('display',v==='hide'?'none':'','important');
  if(type==='background'){
    const section=find(k.slice(0,-11));
    section.style.setProperty('background-color',v,'important');
    section.style.setProperty('--hero-paper',v);
  }
  if(type==='alt')find(k.slice(0,-4)).alt=v;
}
function input(label,tag,k,type){
  const l=document.createElement('label'),i=document.createElement(tag);
  l.textContent=label;l.append(i);controls.append(l);
  if(type)i.type=type;
  if(tag==='textarea')i.rows=6;
  if(tag==='select')i.append(new Option('Visible','show'),new Option('Hidden','hide'));
  if(type!=='color'||value(k))i.value=value(k);i.oninput=()=>update(k,i.value);
  return i;
}
function edit(scroll=true){
  controls.replaceChildren();
  const k=field.value;
  $('#reset').disabled=!k;
  doc.querySelectorAll('[data-active]').forEach(e=>e.removeAttribute('data-active'));
  if(!k){controls.textContent='No matching fields on this page.';return}
  const el=find(k);
  if(el){el.dataset.active='';if(scroll)el.scrollIntoView({block:'center'})}
  if(kind.value==='image'){
    if(k.includes(':portrait:')&&portraits.length){
      const gallery=document.createElement('div');
      gallery.className='portrait-options';
      portraits.forEach((url,i)=>{
        const choice=document.createElement('button'),photo=document.createElement('img');
        choice.type='button';photo.src=source(url);photo.alt='Portrait '+(i+1);
        choice.setAttribute('aria-pressed',String(value(k)===url));
        choice.append(photo);choice.onclick=()=>{update(k,url);edit(false)};
        gallery.append(choice);
      });
      controls.append('Choose a team portrait or upload another photo.',gallery);
    }
    const file=document.createElement('input');
    file.type='file';file.accept='image/jpeg,image/png,image/webp';file.setAttribute('aria-label','Replace photo');
    controls.append(file,'JPEG, PNG or WebP - 5 MB maximum');
    file.onchange=async()=>{
      if(!file.files[0])return;
      try{const result=await request('upload',file.files[0]);update(k,result.url)}
      catch(e){status(e.message,true)}
    };
    input('Alternative text','textarea',k+':alt');
  }else if(kind.value==='color'){
    input('Global colour','input',k,'color');
    const help=document.createElement('p');
    help.textContent='Publish to update all pages. A custom section background takes priority; reset that section to inherit the global colour.';
    controls.append(help);
  }
  else if(kind.value==='section'){
    input('Display','select',k);
    const bg=input('Section background','input',k+':background','color');
    if(!value(k+':background'))bg.value=value('shared:color:surface');
  }
  else input(kind.value==='link'?'Destination':'Content','textarea',k);
}
function list(k){
  field.replaceChildren();
  for(const [key,[type,label]] of Object.entries(fields)){
    if(type===kind.value)field.add(new Option(label.slice(0,95),key));
  }
  if(k)field.value=k;
  edit(!k);
}
frame.onload=()=>{
  doc=frame.contentDocument;
  const style=doc.createElement('style');
  style.textContent='[data-field]{cursor:pointer} [data-field]:hover,[data-active]{outline:3px solid var(--gold)!important;outline-offset:2px} [data-field]:empty{display:inline-block;min-width:12px;min-height:1em}';
  doc.head.append(style);
  doc.addEventListener('click',e=>{
    e.preventDefault();
    const target=e.target.closest('[data-field],[data-link]');
    if(!target)return;
    const key=target.dataset.field||target.dataset.link;
    kind.value=fields[key][0];list(key);
  });
  list(Object.keys(fields).find(k=>fields[k][0]==='text'));
};
frame.srcdoc=preview.replaceAll('src="photo.php?id=','src="admin.php?view=studio&amp;photo=');
kind.onchange=()=>list();field.onchange=()=>edit();
$('#reset').onclick=()=>{const k=field.value;update(k,fields[k][2]);if(kind.value==='section')update(k+':background','');edit(false)};
for(const mode of ['mobile','desktop'])$('#'+mode).onclick=()=>{
  frame.classList.toggle('mobile',mode==='mobile');
  for(const b of document.querySelectorAll('nav button'))b.setAttribute('aria-pressed',String(b.id===mode));
};
window.onbeforeunload=e=>{if(dirty||busy){e.preventDefault();e.returnValue=''}};
$('#page').onchange=e=>{location.href='admin.php?view=studio&page='+encodeURIComponent(e.target.value)};
async function request(action,photo){
  if(busy)throw Error('Please wait for the current save.');
  busy=true;status('Working...');
  const form=new FormData();
  form.set('csrf',token);form.set('revision',version);form.set('action',action);form.set('changes',JSON.stringify(changes));
  if(photo)form.set('photo',photo);
  document.querySelector('main').inert=true;
  try{
    const res=await fetch(location.href,{method:'POST',body:form});
    if(!res.headers.get('content-type')?.includes('application/json'))throw Error('Session expired or request too large. Sign in again.');
    const data=await res.json();
    if(!res.ok)throw Error(data.error||'Save failed');
    return data;
  }finally{busy=false;document.querySelector('main').inert=false}
}
document.querySelectorAll('[data-action]').forEach(b=>b.onclick=async()=>{
  const a=b.dataset.action;
  if(a!=='draft'&&!confirm(b.textContent+' for this page and shared settings?'))return;
  try{await request(a);dirty=false;location.reload()}catch(e){status(e.message,true)}
});