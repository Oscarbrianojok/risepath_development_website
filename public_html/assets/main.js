'use strict';
document.documentElement.classList.add('js');
const $=(s,c=document)=>c.querySelector(s);
const $$=(s,c=document)=>[...c.querySelectorAll(s)];
const reduced=window.matchMedia('(prefers-reduced-motion: reduce)');
const menuToggle=$('.menu-toggle'),nav=$('#primary-nav'),workToggle=$('.work-toggle'),workMenu=$('#work-menu');
const closeWork=()=>{workToggle?.setAttribute('aria-expanded','false');if(workMenu)workMenu.hidden=true};
const closeMenu=()=>{nav?.classList.remove('is-open');menuToggle?.setAttribute('aria-expanded','false');closeWork()};
if(menuToggle&&nav){
  menuToggle.addEventListener('click',()=>{
    const open=menuToggle.getAttribute('aria-expanded')!=='true';
    menuToggle.setAttribute('aria-expanded',String(open));nav.classList.toggle('is-open',open);if(!open)closeWork();
  });
  nav.querySelectorAll('a').forEach(link=>link.addEventListener('click',closeMenu));
  window.matchMedia('(min-width:1001px)').addEventListener('change',closeMenu);
}
workToggle?.addEventListener('click',()=>{
  const open=workToggle.getAttribute('aria-expanded')!=='true';
  workToggle.setAttribute('aria-expanded',String(open));workMenu.hidden=!open;
});
document.addEventListener('pointerdown',event=>{
  if(!event.target.closest('.nav-work'))closeWork();
  if(menuToggle?.getAttribute('aria-expanded')==='true'&&!event.target.closest('.header-inner'))closeMenu();
});
document.addEventListener('keydown',event=>{
  if(event.key==='Escape' && !event.isComposing){
    if(dialog?.open){event.preventDefault();dialog.close();return}
    if(workToggle?.getAttribute('aria-expanded')==='true'){closeWork();workToggle.focus();return}
    if(menuToggle?.getAttribute('aria-expanded')==='true'){closeMenu();menuToggle.focus()}
  }
});
$('#year')&&( $('#year').textContent=new Date().getFullYear());

// Search index is generated from verified RisePath site content, with no external service.
const entries=Array.isArray(window.RISEPATH_INDEX)?window.RISEPATH_INDEX:[];
const dialog=$('#site-search'),searchInput=$('#site-query'),results=$('#search-results'),searchCount=$('#search-count');
let opener=null;
const normalize=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
const tokens=s=>normalize(s).split(/\s+/).filter(Boolean);
function score(row,terms){
  const title=normalize(row.title),label=normalize(row.label),body=normalize(row.summary+' '+row.keywords);
  let num=0;
  for(const term of terms){
    if(title.includes(term))num+=12;
    else if(label.includes(term))num+=5;
    else if(body.includes(term))num+=2;
    else return 0;
  }
  return num;
}
function renderSearch(){
  if(!results||!searchInput)return;
  const query=searchInput.value.trim(),terms=tokens(query);
  const found=terms.length?entries.map(row=>({row,rank:score(row,terms)})).filter(x=>x.rank>0).sort((a,b)=>b.rank-a.rank).map(x=>x.row):entries.filter(x=>x.label==='Thematic area');
  results.replaceChildren();
  searchCount.textContent=query?(found.length>24?'Showing 24 of '+found.length+' results':found.length+' result'+(found.length===1?'':'s')):'Explore our thematic areas';
  if(!found.length){const empty=document.createElement('p');empty.className='search-empty';empty.textContent='No matching results. Try climate, renewable energy, youth, or partnerships.';results.append(empty);return}
  for(const row of found.slice(0,24)){
    const a=document.createElement('a');a.className='search-result';a.href=row.url;
    const text=document.createElement('div');
    const label=document.createElement('small');label.textContent=row.label;
    const title=document.createElement('strong');title.textContent=row.title;
    const note=document.createElement('p');note.textContent=row.summary;
    const arrow=document.createElement('span');arrow.className='search-arrow';arrow.textContent='↗';arrow.setAttribute('aria-hidden','true');
    text.append(label,title,note);a.append(text,arrow);results.append(a);
  }
}
function openSearch(){
  if(!dialog||typeof dialog.showModal!=='function'){location.href='work.html';return}
  if(dialog.open)return;
  opener=document.activeElement;
  closeMenu();dialog.showModal();document.body.classList.add('dialog-open');
  searchInput.value='';renderSearch();searchInput.focus();
}
$$('.search-trigger,.mobile-search-trigger').forEach(button=>button.addEventListener('click',openSearch));
$('.close-search')?.addEventListener('click',()=>dialog.close());
dialog?.addEventListener('click',event=>{if(event.target===dialog)dialog.close()});
dialog?.addEventListener('close',()=>{
  document.body.classList.remove('dialog-open');
  if(opener&&opener.offsetParent!==null)opener.focus();else menuToggle?.focus();
});
searchInput?.addEventListener('input',renderSearch);
dialog?.addEventListener('keydown',event=>{
  if(event.key==='ArrowDown'&&document.activeElement===searchInput){const first=$('.search-result');if(first){event.preventDefault();first.focus()}}
  if((event.key==='ArrowUp'||event.key==='ArrowDown')&&document.activeElement.matches('.search-result')){
    const links=$$('.search-result');const i=links.indexOf(document.activeElement);event.preventDefault();
    if(event.key==='ArrowUp'&&i===0)searchInput.focus();else links[i+(event.key==='ArrowDown'?1:-1)]?.focus();
  }
});
document.addEventListener('keydown',event=>{
  if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();openSearch()}
});

// Real thematic filtering and searching, including all 36 official focus areas.
const explorer=$('#topic-explorer');
if(explorer){
  const cards=$$('#topic-grid .topic-card'),buttons=$$('[data-filter]',explorer),input=$('#topic-query'),empty=$('#topic-empty'),count=$('#topic-count');
  const init=new URLSearchParams(location.search).get('category');
  let selected=buttons.some(b=>b.dataset.filter===init)?init:'all';
  function filter(){
    let total=0;const terms=tokens(input.value);
    cards.forEach(card=>{
      const row=entries.find(x=>x.label==='Thematic area'&&x.url===card.dataset.topic+'.html');
      const visible=(selected==='all'||selected===card.dataset.category)&&(!terms.length||(row&&score(row,terms)>0));
      card.hidden=!visible;
      if(visible)total++;
    });
    buttons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.filter===selected)));
    count.textContent=total+' thematic area'+(total===1?'':'s')+(input.value.trim()?' found':'');
    empty.hidden=total!==0;
  }
  buttons.forEach(button=>button.addEventListener('click',()=>{
    selected=button.dataset.filter;
    const url=new URL(location.href);
    if(selected==='all')url.searchParams.delete('category');else url.searchParams.set('category',selected);
    history.replaceState(null,'',url);filter();
  }));
  input.addEventListener('input',filter);
  $('#reset-filter')?.addEventListener('click',()=>{selected='all';input.value='';const url=new URL(location.href);url.searchParams.delete('category');history.replaceState(null,'',url);filter();input.focus()});
  filter();
}

// Homepage focus filter: keep the six area links visible when JavaScript is unavailable.
const homeFocus=$('#home-focus');
if(homeFocus){
  const homeCards=$$('#home-topic-grid .topic-card');
  const homeStatus=$('#home-topic-status');
  homeFocus.closest('.home-filter').hidden=false;
  const filterHome=()=>{
    const focus=homeFocus.value;
    let count=0;
    homeCards.forEach(card=>{
      const visible=focus==='all'||card.dataset.category===focus;
      card.hidden=!visible;
      if(visible){count++;card.classList.add('rise-visible')}
    });
    homeStatus.textContent=count+' thematic areas displayed.';
  };
  homeFocus.addEventListener('change',filterHome);
}

// Progressive enhancement: content always exists and is readable without animation.
if(!reduced.matches&&'IntersectionObserver' in window){
  const candidates=$$('.team-card,.reference-approach-copy,.reference-approach-list>div,.intro-grid,.topic-card,.feature,.principles-inner,.partner-banner-inner,.editorial,.identity-layout,.purpose-layout,.topic-detail,.inquiry-layout,.section-head');
  const observer=new IntersectionObserver(records=>{
    for(const record of records)if(record.isIntersecting){record.target.classList.add('rise-visible');observer.unobserve(record.target)}
  },{threshold:0.08,rootMargin:'0px 0px -25px 0px'});
  candidates.forEach((element,i)=>{
    if(element.getBoundingClientRect().top>window.innerHeight){element.classList.add('rise-animate');element.style.setProperty('--reveal-delay',(element.classList.contains('topic-card')?i%3*45:0)+'ms');observer.observe(element)}
  });
  reduced.addEventListener('change',()=>{if(reduced.matches){observer.disconnect();candidates.forEach(x=>x.classList.remove('rise-animate'))}});
}
const header=$('.header'),progress=$('.reading-progress'),topButton=$('.back-top');let scrollPending=false;
function updateScroll(){
  const pos=Math.max(0,window.scrollY),max=Math.max(1,document.documentElement.scrollHeight-window.innerHeight);
  if(progress)progress.style.transform='scaleX('+Math.min(1,pos/max)+')';
  header?.classList.toggle('scrolled',pos>35);
  if(topButton)topButton.hidden=pos<700;
  scrollPending=false;
}
window.addEventListener('scroll',()=>{if(!scrollPending){scrollPending=true;requestAnimationFrame(updateScroll)}},{passive:true});
window.addEventListener('resize',updateScroll);updateScroll();
topButton?.addEventListener('click',()=>window.scrollTo({top:0,behavior:reduced.matches?'instant':'smooth'}));
const secLinks=$$('.section-nav a');
if(secLinks.length&&'IntersectionObserver' in window){
  const sections=secLinks.map(a=>document.getElementById(a.hash.slice(1))).filter(Boolean);
  const watch=new IntersectionObserver(records=>{
    for(const record of records)if(record.isIntersecting){
      secLinks.forEach(a=>{if(a.hash==='#'+record.target.id)a.setAttribute('aria-current','location');else a.removeAttribute('aria-current')});
    }
  },{rootMargin:'-20% 0px -55% 0px'});
  sections.forEach(x=>watch.observe(x));
}

// Partnership form: preserve entered text on errors, contextual selection, honest delivery status.
const form=$('#partnership-form');
if(form){
  const submitButton=$('#submit-button'),status=$('#form-status'),area=$('#thematic-area'),proposal=$('#proposal'),counter=$('#proposal-count');
  const fromArea=new URLSearchParams(location.search).get('area');
  if(fromArea&&[...area.options].some(option=>option.value===fromArea))area.value=fromArea;
  function updateCounter(){if(counter)counter.textContent=proposal.value.length.toLocaleString('en-UG')+' / 5,000'}
  proposal.addEventListener('input',updateCounter);updateCounter();
  const report=(message,type)=>{status.className='status '+type;status.textContent=message};
  form.addEventListener('submit',async event=>{
    event.preventDefault();
    if(!form.reportValidity()||submitButton.disabled)return;
    const buttonText=submitButton.textContent;
    submitButton.disabled=true;submitButton.textContent='Submitting…';form.setAttribute('aria-busy','true');report('Submitting your inquiry. Please wait.','pending');
    const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),20000);
    try{
      const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'},credentials:'same-origin',signal:controller.signal});
      const data=await response.json().catch(()=>null);
      if(!response.ok||!data||data.success!==true){
        report(data&&typeof data.message==='string'?data.message:'We could not submit your inquiry. Please try again later.','error');return
      }
      form.reset();
      if(fromArea && [...area.options].some(option=>option.value===fromArea))area.value=fromArea;
      updateCounter();report(data.message||'Thank you. Your partnership inquiry has been received.','success');
    }catch(error){
      report(error.name==='AbortError'?'The server did not respond in time. Your inquiry may have been received. Contact the partnership team if you are unsure.':'Unable to connect. Please check your connection and try again.','error');
    }finally{
      clearTimeout(timer);submitButton.disabled=false;submitButton.textContent=buttonText;form.removeAttribute('aria-busy')
    }
  });
}

// Live content from the private CMS, rendered using text nodes rather than HTML.
fetch('content-feed.php',{headers:{Accept:'application/json'}}).then(r=>{if(!r.ok)throw Error('Feed unavailable');return r.json()}).then(data=>{
  const live=Array.isArray(data.entries)?data.entries.filter(x=>x&&typeof x.title==='string'&&typeof x.summary==='string'&&/^updates\.php\?post=[a-f0-9]{24}$/.test(x.url)):[];
  entries.push(...live);
  if(dialog?.open)renderSearch();
  const latest=$('#latest-updates'),grid=$('#latest-grid');
  if(latest&&grid&&live.length){
    for(const item of live.slice(0,3)){
      const card=document.createElement('article');card.className='update-card';
      const a=document.createElement('a');a.href=item.url;
      const meta=document.createElement('div');meta.className='update-meta';meta.textContent=item.label+' · '+item.date;
      const h=document.createElement('h3');h.textContent=item.title;
      const p=document.createElement('p');p.textContent=item.summary;
      const link=document.createElement('span');link.className='text-link';link.textContent='Read more →';
      a.append(meta,h,p,link);card.append(a);grid.append(card);
    }
    latest.hidden=false;
  }
}).catch(()=>{});
$('#copy-update')?.addEventListener('click',async event=>{
  try{await navigator.clipboard.writeText(event.currentTarget.dataset.url);$('#copy-status').textContent='Link copied.'}
  catch{$('#copy-status').textContent='Copy the link from your browser address bar.'}
});
