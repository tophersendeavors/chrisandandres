const translations = {
  en: {
    exclusive:'Exclusive',
    littleThings:'When I Knew He Was Serious',
    littleThingsDesc:'How did Andrés know Chris was serious about him? The answer was hiding in the weather app.',
    generations:'You Let Strangers See Your Photos?',
    generationsDesc:'One photo album, two generations and a question Chris never thought to ask at the drugstore.',
    partIWant:'One Day, Without a Phone',
    partIWantDesc:'On a call between Lima and Los Angeles, Andrés imagines the first thing he’d do if we lived together.',
    finallyHome:'Can You Come Here?',
    finallyHomeDesc:'Remember that late-night call? Imagine a morning when all Andrés has to do is call out from the kitchen.',
    all:'All', original:'Website video', tiktok:'From TikTok', open:'Watch', close:'Close video', external:'View on TikTok', shop:'Explore Two Eras', nativeNote:'This video plays on our website with no TikTok sign-in.', tiktokNote:'This video is played by TikTok. If the player is unavailable on your device, use the link below.', filter:'Video categories', originalFilter:'Our videos', storyFilter:'Our story', lifeFilter:'Our life', noVideos:'More videos are on the way.', load:'Loading TikTok player…', ready:'TikTok player loaded. Tap play if it doesn’t start.', christmas:'A little Christmas together', christmasDesc:'A festive moment from Chris & Andrés.', story:'32 years apart. One unexpected love story.', swipe:'It all started with a swipe.', blessed:'Blessed, not stressed.', tiktokDesc:'Watch this post here, or visit our TikTok profile to see more.', preview:'PREVIEW ONLY · NOT THE LIVE WEBSITE' },
  es: {
    exclusive:'Exclusivo',
    littleThings:'Cuando supe que iba en serio',
    littleThingsDesc:'¿Cómo supo Andrés que Chris iba en serio? La pista estaba en la aplicación del clima.',
    generations:'¿Dejabas que desconocidos vieran tus fotos?',
    generationsDesc:'Un álbum de fotos, dos generaciones y una pregunta que a Chris nunca se le ocurrió hacer cuando llevaba sus fotos a revelar.',
    partIWant:'Algún día, sin teléfono',
    partIWantDesc:'En una videollamada entre Lima y Los Ángeles, Andrés imagina lo primero que haría si viviéramos juntos.',
    finallyHome:'¿Puedes venir un ratito?',
    finallyHomeDesc:'¿Te acuerdas de esa llamada de anoche? Imagina una mañana en la que a Andrés le basta con llamar a Chris desde la cocina.',
    all:'Todos',original:'Video del sitio',tiktok:'Desde TikTok',open:'Ver',close:'Cerrar video',external:'Ver en TikTok',shop:'Explorar Two Eras',nativeNote:'Este video se reproduce aquí sin iniciar sesión en TikTok.',tiktokNote:'TikTok reproduce este video. Si no está disponible en tu dispositivo, usa el enlace de abajo.',filter:'Categorías de videos',originalFilter:'Nuestros videos',storyFilter:'Nuestra historia',lifeFilter:'Nuestra vida',noVideos:'Pronto tendremos más videos.',load:'Cargando reproductor de TikTok…',ready:'Reproductor de TikTok cargado. Pulsa reproducir si no comienza.',christmas:'Una pequeña Navidad juntos',christmasDesc:'Un momento festivo de Chris y Andrés.',story:'32 años de diferencia. Una historia de amor inesperada.',swipe:'Todo empezó con un deslizamiento.',blessed:'Bendecidos, sin estrés.',tiktokDesc:'Mira esta publicación aquí o visita nuestro perfil de TikTok para ver más.',preview:'VISTA PREVIA · NO ES EL SITIO PUBLICADO'}
};
const exclusives = [
  {key:'littleThings', group:'story', file:'little-things', duration:'0:18'},
  {key:'generations', group:'life', file:'generations', duration:'0:24'},
  {key:'partIWant', group:'story', file:'part-i-want', duration:'0:25'},
  {key:'finallyHome', group:'life', file:'finally-home', duration:'0:25'}
].map((v,i)=>({...v, type:'native', number:'0'+(i+1), image:'exclusives/'+v.file+'.jpg', src:'exclusives/'+v.file+'.mp4'}));
const catalog = [
  ...exclusives,
  {key:'christmas',type:'native',group:'life',image:'featured-poster.jpg',src:'featured.mp4'},
  {key:'story',type:'tiktok',group:'story',image:'tiktok-1.jpg',id:'7720751181395430687',path:'video'},
  {key:'swipe',type:'tiktok',group:'story',image:'tiktok-3.jpg',id:'7720717201682009358',path:'video'},
  {key:'blessed',type:'tiktok',group:'life',image:'tiktok-2.jpg',id:'7720722082488651039',path:'photo'}
];
const params=new URLSearchParams(location.search);let storedLang='en';try{storedLang=sessionStorage.getItem('ca-lang')||'en'}catch{};let lang=params.get('lang')==='es'?'es':(params.get('lang')==='en'?'en':storedLang==='es'?'es':'en'), currentFilter='all',activeVideo=null;
let t=()=>translations[lang];
const $=id=>document.getElementById(id);
function renderVideos(){const grid=$('videoGrid');if(!grid)return;const vids=grid.hasAttribute('data-exclusives')?exclusives:catalog.filter(v=>currentFilter==='all'||currentFilter==='native'&&v.type==='native'||v.group===currentFilter);grid.replaceChildren();vids.forEach(v=>{const b=document.createElement('button');b.type='button';b.className='video-card';b.dataset.videoId=v.key;b.setAttribute('aria-label',t().open+': '+t()[v.key]);const thumb=document.createElement('span');thumb.className='thumb';const im=document.createElement('img');im.src='/assets/personal-v2/'+v.image;im.alt='';im.loading='lazy';const play=document.createElement('span');play.className='play';play.setAttribute('aria-hidden','true');play.textContent='▶';thumb.append(im,play);const meta=document.createElement('span');meta.className='meta';meta.textContent=v.number?v.number+' · '+t().exclusive+' · '+v.duration:v.type==='native'?t().original:t().tiktok;const title=document.createElement('span');title.className='video-title';title.textContent=t()[v.key];b.append(thumb,meta,title);b.addEventListener('click',()=>openVideo(v,b));grid.append(b)});if(!vids.length){grid.textContent=t().noVideos};}
function applyLang(){document.documentElement.lang=lang;try{sessionStorage.setItem('ca-lang',lang)}catch{};document.querySelectorAll('[data-en][data-es]').forEach(el=>{el.textContent=el.dataset[lang]});$('language').textContent=lang==='en'?'ES / Español':'EN / English';document.querySelectorAll('[data-filter]').forEach(b=>b.textContent=t()[b.dataset.label]);document.querySelectorAll('a[data-lang-link]').forEach(a=>{const u=new URL(a.getAttribute('href'),location.href);u.searchParams.set('lang',lang);a.href=u.href});renderVideos();if(activeVideo)updateDialog(activeVideo);}
function updateDialog(v){$('videoTitle').textContent=t()[v.key];$('videoDescription').textContent=v.type==='native'?t()[v.key+'Desc']:t().tiktokDesc;$('playerStatus').textContent=v.type==='native'?t().nativeNote:t().tiktokNote;$('closeVideo').setAttribute('aria-label',t().close);$('watchExternal').textContent=t().external;$('watchExternal').hidden=v.type==='native';$('watchExternal').href=v.type==='tiktok'?'https://www.tiktok.com/@chrisandandres/'+v.path+'/'+v.id:'#';$('dialogShop').textContent=t().shop}
let returnFocus=null;
function openVideo(v,button){const dialog=$('videoDialog'),box=$('playerBox');activeVideo=v;returnFocus=button;box.replaceChildren();updateDialog(v);if(v.type==='native'){const video=document.createElement('video');video.controls=true;video.dataset.videoId=v.key;video.setAttribute('aria-labelledby','videoTitle');video.playsInline=true;video.preload='metadata';video.poster='/assets/personal-v2/'+v.image;video.src='/assets/personal-v2/'+v.src;box.append(video);dialog.showModal();video.play().catch(()=>{if(activeVideo===v&&video.error){const link=document.createElement('a');link.href=video.src;link.textContent=t().open+' · '+t()[v.key];$('playerStatus').replaceChildren(link);}});}else{const iframe=document.createElement('iframe');iframe.src='https://www.tiktok.com/player/v1/'+v.id+'?controls=1&description=1&music_info=0&autoplay=1';iframe.title=t()[v.key];iframe.allow='autoplay; encrypted-media; fullscreen; picture-in-picture';iframe.allowFullscreen=true;iframe.referrerPolicy='strict-origin-when-cross-origin';box.append(iframe);dialog.showModal();}}
$('language').addEventListener('click',()=>{lang=lang==='en'?'es':'en';applyLang()});
$('menuButton').addEventListener('click',()=>{const open=$('mainNav').classList.toggle('open');$('menuButton').setAttribute('aria-expanded',String(open))});
$('mainNav').addEventListener('click',e=>{if(e.target.closest('a')){$('mainNav').classList.remove('open');$('menuButton').setAttribute('aria-expanded','false')}});
document.querySelectorAll('[data-filter]').forEach(b=>b.addEventListener('click',()=>{currentFilter=b.dataset.filter;document.querySelectorAll('[data-filter]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));renderVideos()}));
$('closeVideo').addEventListener('click',()=>$('videoDialog').close());$('videoDialog').addEventListener('click',e=>{if(e.target===$('videoDialog'))$('videoDialog').close()});$('videoDialog').addEventListener('close',()=>{const video=$('playerBox').querySelector('video');if(video){video.pause();video.removeAttribute('src');video.load();}$('playerBox').replaceChildren();activeVideo=null;returnFocus?.focus()});
applyLang();
