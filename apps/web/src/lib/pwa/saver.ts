/**
 * The installable web app's script (K-4-23, PLT-01): data saver, the offline note, and the service
 * worker, in one small script that runs first in <body>, before any photo. It is not a React
 * component, so it adds nothing to any page's JavaScript bundle (the budgets, K-3-19, leave
 * results pages about 1 KB).
 *
 * Data saver (12 §2.3 "an option, also triggered by the browser's save-data signal: smaller
 * images, no previews"; 08 §9 low data). The choice is the visitor's, kept on the device
 * (`localStorage`), never on the server: pages are the same for everyone and kept at the edge
 * (K-3-18). Without a choice, the browser's own signal decides (`navigator.connection.saveData`).
 * While it is on, `<html data-saver="on">`, and CSS (globals.css) hides what is marked
 * `data-saver-defer`: photos that load lazily, which the browser then never fetches. The first
 * photos of a page still load. The switch is any `[data-saver-toggle]` button (its aria-pressed is
 * kept true to the state); `[data-saver-show]` shows the rest of the gallery it is in.
 *
 * Offline: `<html data-offline>` while the browser has no connection, which shows
 * `[data-offline-only]` (the note that a page may be a copy kept on the device).
 *
 * The service worker (public/sw.js) is registered once the page has loaded, in production builds.
 */
export const SAVER_KEY = "marketeka:data-saver";

type SaverWindow = {
  localStorage?: { getItem(key: string): string | null };
  navigator?: { connection?: { saveData?: boolean } };
};

/** Whether data saver is on: the visitor's choice, else the browser's signal. (The script's rule.) */
export function saverOn(view: SaverWindow): boolean {
  let choice: string | null = null;
  try {
    choice = view.localStorage?.getItem(SAVER_KEY) ?? null;
  } catch {
    choice = null; // storage blocked: follow the browser
  }
  if (choice === "on") return true;
  if (choice === "off") return false;
  return view.navigator?.connection?.saveData === true;
}

/** sessionStorage's key for this tab's random id (product analytics, K-4-25). */
export const TAB_KEY = "marketeka:tab";

/**
 * Product analytics (K-4-25, lib/analytics/events.ts), production builds only: a random id for
 * this tab (sessionStorage: gone with the tab), a queue sent by sendBeacon when the page is hidden,
 * `[data-event]` links when followed, `[data-event-view]` elements once shown (also after an
 * in-site navigation), and the page's Core Web Vitals (LCP, CLS, INP) from the browser's own
 * PerformanceObserver. Nothing at all when the browser asks not to be tracked.
 */
function analyticsPart(eventsUrl: string): string {
  return `var E=${JSON.stringify(eventsUrl)},Q=[],T,O=navigator.globalPrivacyControl===true||navigator.doNotTrack==="1";
function rnd(){var s="",c="abcdefghijklmnopqrstuvwxyz0123456789";for(var i=0;i<24;i++)s+=c.charAt(Math.floor(Math.random()*36));return s}
try{T=sessionStorage.getItem(${JSON.stringify(TAB_KEY)});if(!T){T=rnd();sessionStorage.setItem(${JSON.stringify(TAB_KEY)},T)}}catch(e){T=rnd()}
function send(){if(!Q.length)return;var b=JSON.stringify({platform:"web",anon:T,events:Q.splice(0,20)});try{if(!(navigator.sendBeacon&&navigator.sendBeacon(E,b)))fetch(E,{method:"POST",body:b,keepalive:true,headers:{"Content-Type":"text/plain"}})}catch(e){}}
function track(n,p){if(O)return;Q.push({name:n,at:Date.now(),props:p||{}});if(Q.length>=20)send()}
function props(el){try{return JSON.parse(el.getAttribute("data-event-props")||"{}")}catch(e){return{}}}
function views(){var v=d.querySelectorAll("[data-event-view]:not([data-event-sent])");for(var i=0;i<v.length;i++){v[i].setAttribute("data-event-sent","");track(v[i].getAttribute("data-event-view"),props(v[i]))}}
window.marketekaTrack=track;
d.addEventListener("click",function(e){var t=e.target&&e.target.closest?e.target.closest("[data-event]"):null;if(t)track(t.getAttribute("data-event"),props(t))},true);
d.addEventListener("DOMContentLoaded",function(){views();try{new MutationObserver(views).observe(d.body,{childList:true,subtree:true})}catch(e){}});
var P=location.pathname,G=/^\\/(en|si|ta)\\/?$/.test(P)?"home":/^\\/(en|si|ta)\\/ads(\\/|$)/.test(P)?"results":/^\\/(en|si|ta)\\/ad\\//.test(P)?"ad":"other",
C=navigator.connection&&navigator.connection.effectiveType,N=["slow-2g","2g","3g","4g"].indexOf(C)<0?"unknown":C,V={LCP:0,CLS:0,INP:0},S={},W=false;
function ob(k,y,f,o){try{var x=new PerformanceObserver(function(l){l.getEntries().forEach(f)});o=o||{};o.type=y;o.buffered=true;x.observe(o);S[k]=1}catch(e){}}
ob("LCP","largest-contentful-paint",function(e){V.LCP=e.startTime});
ob("CLS","layout-shift",function(e){if(!e.hadRecentInput)V.CLS+=e.value});
ob("INP","event",function(e){if(e.interactionId&&e.duration>V.INP)V.INP=e.duration},{durationThreshold:40});
function vit(){if(W)return;W=true;for(var k in V)if(S[k]&&(V[k]>0||k==="CLS"))track("web_vital",{metric:k,value:Math.round(V[k]*1000)/1000,page:G,network:N})}
d.addEventListener("visibilitychange",function(){if(d.visibilityState==="hidden"){vit();send()}});addEventListener("pagehide",function(){vit();send()});`;
}

/**
 * The script. Only a production build registers the service worker and sends analytics, to
 * `eventsUrl` (the API's POST /api/v1/events). In every build it marks <html> `data-scrolled` once
 * the page has moved, so the top bar over the home page's band turns white (globals.css).
 */
export function appScript(production: boolean, eventsUrl = ""): string {
  const key = JSON.stringify(SAVER_KEY);
  return `(function(){var d=document,h=d.documentElement;
try{var c=localStorage.getItem(${key}),n=navigator.connection;if(c==="on"||(c===null&&n&&n.saveData===true))h.setAttribute("data-saver","on")}catch(e){}
function sync(){var on=h.getAttribute("data-saver")==="on",b=d.querySelectorAll("[data-saver-toggle]");for(var i=0;i<b.length;i++)b[i].setAttribute("aria-pressed",on?"true":"false")}
function net(){if(navigator.onLine===false)h.setAttribute("data-offline","");else h.removeAttribute("data-offline")}
net();addEventListener("online",net);addEventListener("offline",net);d.addEventListener("DOMContentLoaded",sync);
function sc(){if((typeof scrollY==="number"?scrollY:0)>8)h.setAttribute("data-scrolled","");else h.removeAttribute("data-scrolled")}sc();addEventListener("scroll",sc,{passive:true});
d.addEventListener("click",function(e){var t=e.target&&e.target.closest?e.target:null;if(!t)return;
if(t.closest("[data-saver-toggle]")){var on=h.getAttribute("data-saver")!=="on";if(on)h.setAttribute("data-saver","on");else h.removeAttribute("data-saver");try{localStorage.setItem(${key},on?"on":"off")}catch(e){}sync();return}
var s=t.closest("[data-saver-show]"),g=s&&s.closest("[data-saver-gallery]");if(g)g.setAttribute("data-saver-shown","")});
${production ? `if("serviceWorker"in navigator)addEventListener("load",function(){navigator.serviceWorker.register("/sw.js",{scope:"/",updateViaCache:"none"}).catch(function(){})});` : ""}
${production && eventsUrl !== "" ? analyticsPart(eventsUrl) : ""}
})();`;
}
