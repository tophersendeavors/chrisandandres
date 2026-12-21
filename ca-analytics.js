(() => {
  'use strict';
  const id = 'G-C0BXJXJ0YT';
  const key = 'ca-analytics-v1';
  if (!['chrisandandres.com','www.chrisandandres.com'].includes(location.hostname) ||
      !/^\/(?:two-eras\/|support\/|terms\/|privacy\/|videos\/)?(?:index\.html)?$/.test(location.pathname) ||
      window.caAnalyticsReady) return;
  window.caAnalyticsReady = true;
  let choice;
  try { choice = localStorage.getItem(key); } catch {}
  function start() {
    if (window['ga-disable-' + id] === true) return;
    window.dataLayer = window.dataLayer || [];
    function gtag(){ window.dataLayer.push(arguments); }
    gtag('consent','default',{analytics_storage:'granted',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});
    gtag('js',new Date());
    let ref = '';
    try { ref = new URL(document.referrer).origin + '/'; } catch {}
    gtag('config',id,{page_location:location.origin + location.pathname,page_referrer:ref,
      allow_google_signals:false,allow_ad_personalization_signals:false});
    const js = document.createElement('script');
    js.async = true;
    js.src = 'https://www.googletagmanager.com/gtag/js?id=' + id;
    document.head.append(js);
  }
  const box = document.createElement('aside');
  const msg = document.createElement('span');
  const policy = document.createElement('a');
  policy.href = '/privacy/';
  policy.style.color = 'inherit';
  const yes = document.createElement('button'), no = document.createElement('button');
  const settings = document.createElement('button');
  for (const b of [yes,no,settings]) {
    b.type = 'button';
    b.style.cssText = 'font:inherit;color:#42293c;background:#fff;border:1px solid #80576b;border-radius:20px;padding:7px 14px;cursor:pointer';
  }
  settings.style.cssText += ';display:block;margin:12px auto;font:13px system-ui';
  box.style.cssText = 'position:fixed;z-index:9999;left:50%;bottom:12px;transform:translateX(-50%);width:min(540px,94vw);box-sizing:border-box;padding:16px;display:flex;gap:10px;align-items:center;justify-content:center;flex-wrap:wrap;background:#fffaf5;color:#352233;border:1px solid #dbc9bd;border-radius:16px;box-shadow:0 5px 25px #24112226;font:14px/1.45 system-ui;text-align:center';
  function translate(){
    const es = document.documentElement.lang.startsWith('es');
    msg.textContent = es ? '¿Aceptas las cookies de Google Analytics para saber cómo se usa el sitio y de dónde llegan las visitas?' : 'May we use Google Analytics cookies to see which pages people visit and how they find us?';
    policy.textContent = es ? 'Privacidad' : 'Privacy';
    settings.textContent = es ? 'Preferencias de analítica' : 'Analytics settings';
    yes.textContent = es ? 'Aceptar' : 'Allow';
    no.textContent = es ? 'Rechazar' : 'Decline';
  }
  translate();
  new MutationObserver(translate).observe(document.documentElement,{attributes:true,attributeFilter:['lang']});
  box.append(msg,policy,yes,no);
  document.body.append(settings);
  settings.onclick = () => { document.body.append(box); no.focus(); };
  function save(value){
    try { localStorage.setItem(key,value); } catch {}
    box.remove();
    if (choice === value) return;
    choice = value;
    window['ga-disable-' + id] = value !== 'yes';
    if (value === 'yes') {
      if (document.querySelector('script[src*="gtag/js"]')) location.reload();
      else start();
    }
    else {
      for (const part of document.cookie.split(';')) {
        const name = part.split('=')[0].trim();
        if (/^_ga(_|$)/.test(name)) {
          for (const domain of ['', '; Domain=chrisandandres.com'])
            document.cookie = name + '=; Max-Age=0; Path=/' + domain;
        }
      }
    }
  }
  yes.onclick = () => save('yes');
  no.onclick = () => save('no');
  if (choice === 'yes') start();
  else if (choice !== 'no') document.body.append(box);
})();