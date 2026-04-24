// Aana Network — shared JS helpers.

/** MD5 hex digest (lowercase) — for Gravatar seeds. */
window.md5 = function md5(input){function r(a,b){return a<<b|a>>>32-b}function t(a,b){var c,d,e,f,g;e=a&2147483648;f=b&2147483648;c=a&1073741824;d=b&1073741824;g=(a&1073741823)+(b&1073741823);if(c&d)return g^2147483648^e^f;if(c|d){if(g&1073741824)return g^3221225472^e^f;else return g^1073741824^e^f}else return g^e^f}function u(b,c,d,e,f,g,h){b=t(b,t(t((c&d)|((~c)&e),f),h));return t(r(b,g),c)}function v(b,c,d,e,f,g,h){b=t(b,t(t((c&e)|(d&(~e)),f),h));return t(r(b,g),c)}function w(b,c,d,e,f,g,h){b=t(b,t(t(c^d^e,f),h));return t(r(b,g),c)}function x(b,c,d,e,f,g,h){b=t(b,t(t(d^(c|(~e)),f),h));return t(r(b,g),c)}function y(a){for(var b="",c="",d=0;d<=3;d++){c=(a>>>d*8)&255;c="0"+c.toString(16);b+=c.substr(c.length-2,2)}return b}var z=[],A,B,C,D,E,F,G,H,I;input=function(a){a=a.replace(/\r\n/g,"\n");var b="";for(var c=0;c<a.length;c++){var d=a.charCodeAt(c);if(d<128)b+=String.fromCharCode(d);else if(d>127&&d<2048){b+=String.fromCharCode((d>>6)|192);b+=String.fromCharCode((d&63)|128)}else{b+=String.fromCharCode((d>>12)|224);b+=String.fromCharCode(((d>>6)&63)|128);b+=String.fromCharCode((d&63)|128)}}return b}(input);z=function(a){var b=a.length;var c=b+8;var d=(c-(c%64))/64;var e=(d+1)*16;var f=Array(e-1);var g=0,h=0;while(h<b){g=(h-(h%4))/4;f[g]|=a.charCodeAt(h)<<(h%4)*8;h++}g=(h-(h%4))/4;f[g]|=128<<(h%4)*8;f[e-2]=b<<3;f[e-1]=b>>>29;return f}(input);E=1732584193;F=4023233417;G=2562383102;H=271733878;for(A=0;A<z.length;A+=16){B=E;C=F;D=G;I=H;E=u(E,F,G,H,z[A+0],7,3614090360);H=u(H,E,F,G,z[A+1],12,3905402710);G=u(G,H,E,F,z[A+2],17,606105819);F=u(F,G,H,E,z[A+3],22,3250441966);E=u(E,F,G,H,z[A+4],7,4118548399);H=u(H,E,F,G,z[A+5],12,1200080426);G=u(G,H,E,F,z[A+6],17,2821735955);F=u(F,G,H,E,z[A+7],22,4249261313);E=u(E,F,G,H,z[A+8],7,1770035416);H=u(H,E,F,G,z[A+9],12,2336552879);G=u(G,H,E,F,z[A+10],17,4294925233);F=u(F,G,H,E,z[A+11],22,2304563134);E=u(E,F,G,H,z[A+12],7,1804603682);H=u(H,E,F,G,z[A+13],12,4254626195);G=u(G,H,E,F,z[A+14],17,2792965006);F=u(F,G,H,E,z[A+15],22,1236535329);E=v(E,F,G,H,z[A+1],5,4129170786);H=v(H,E,F,G,z[A+6],9,3225465664);G=v(G,H,E,F,z[A+11],14,643717713);F=v(F,G,H,E,z[A+0],20,3921069994);E=v(E,F,G,H,z[A+5],5,3593408605);H=v(H,E,F,G,z[A+10],9,38016083);G=v(G,H,E,F,z[A+15],14,3634488961);F=v(F,G,H,E,z[A+4],20,3889429448);E=v(E,F,G,H,z[A+9],5,568446438);H=v(H,E,F,G,z[A+14],9,3275163606);G=v(G,H,E,F,z[A+3],14,4107603335);F=v(F,G,H,E,z[A+8],20,1163531501);E=v(E,F,G,H,z[A+13],5,2850285829);H=v(H,E,F,G,z[A+2],9,4243563512);G=v(G,H,E,F,z[A+7],14,1735328473);F=v(F,G,H,E,z[A+12],20,2368359562);E=w(E,F,G,H,z[A+5],4,4294588738);H=w(H,E,F,G,z[A+8],11,2272392833);G=w(G,H,E,F,z[A+11],16,1839030562);F=w(F,G,H,E,z[A+14],23,4259657740);E=w(E,F,G,H,z[A+1],4,2763975236);H=w(H,E,F,G,z[A+4],11,1272893353);G=w(G,H,E,F,z[A+7],16,4139469664);F=w(F,G,H,E,z[A+10],23,3200236656);E=w(E,F,G,H,z[A+13],4,681279174);H=w(H,E,F,G,z[A+0],11,3936430074);G=w(G,H,E,F,z[A+3],16,3572445317);F=w(F,G,H,E,z[A+6],23,76029189);E=w(E,F,G,H,z[A+9],4,3654602809);H=w(H,E,F,G,z[A+12],11,3873151461);G=w(G,H,E,F,z[A+15],16,530742520);F=w(F,G,H,E,z[A+2],23,3299628645);E=x(E,F,G,H,z[A+0],6,4096336452);H=x(H,E,F,G,z[A+7],10,1126891415);G=x(G,H,E,F,z[A+14],15,2878612391);F=x(F,G,H,E,z[A+5],21,4237533241);E=x(E,F,G,H,z[A+12],6,1700485571);H=x(H,E,F,G,z[A+3],10,2399980690);G=x(G,H,E,F,z[A+10],15,4293915773);F=x(F,G,H,E,z[A+1],21,2240044497);E=x(E,F,G,H,z[A+8],6,1873313359);H=x(H,E,F,G,z[A+15],10,4264355552);G=x(G,H,E,F,z[A+6],15,2734768916);F=x(F,G,H,E,z[A+13],21,1309151649);E=x(E,F,G,H,z[A+4],6,4149444226);H=x(H,E,F,G,z[A+11],10,3174756917);G=x(G,H,E,F,z[A+2],15,718787259);F=x(F,G,H,E,z[A+9],21,3951481745);E=t(E,B);F=t(F,C);G=t(G,D);H=t(H,I)}return (y(E)+y(F)+y(G)+y(H)).toLowerCase()};

/** Build a Gravatar URL for a seed (typically a lowercase user id). */
window.avatarUrl = function(seed, size) {
  size = size || 72;
  return 'https://www.gravatar.com/avatar/' + window.md5(String(seed).toLowerCase()) + '?d=identicon&s=' + size;
};

/** Relative-time formatter ("just now", "5m", "2h", "3d", date). */
window.relTime = function(iso) {
  if (!iso) return '';
  const then = new Date(iso).getTime();
  if (!then) return '';
  const diff = Math.floor((Date.now() - then) / 1000);
  if (diff < 30) return 'just now';
  if (diff < 60) return diff + 's';
  if (diff < 3600) return Math.floor(diff / 60) + 'm';
  if (diff < 86400) return Math.floor(diff / 3600) + 'h';
  if (diff < 604800) return Math.floor(diff / 86400) + 'd';
  return new Date(iso).toLocaleDateString();
};

// ---------- PWA: service worker + install prompt ----------
window.Aana = window.Aana || {};

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/service-worker.js').catch(err => {
      console.warn('SW registration failed:', err);
    });
  });
}

// Capture beforeinstallprompt so we can trigger it from a button later.
let deferredInstallPrompt = null;
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  deferredInstallPrompt = e;
  window.dispatchEvent(new CustomEvent('an:install-available'));
});
window.Aana.canInstall = () => !!deferredInstallPrompt;
window.Aana.promptInstall = async () => {
  if (!deferredInstallPrompt) return false;
  deferredInstallPrompt.prompt();
  const choice = await deferredInstallPrompt.userChoice;
  deferredInstallPrompt = null;
  return choice && choice.outcome === 'accepted';
};

// ---------- Web Push ----------
function urlB64ToUint8Array(base64) {
  const padding = '='.repeat((4 - base64.length % 4) % 4);
  const clean = (base64 + padding).replace(/-/g, '+').replace(/_/g, '/');
  const raw = atob(clean);
  const arr = new Uint8Array(raw.length);
  for (let i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
  return arr;
}

window.Aana.pushSupported = () =>
  'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

window.Aana.pushStatus = async () => {
  if (!window.Aana.pushSupported()) return 'unsupported';
  if (Notification.permission === 'denied') return 'denied';
  const reg = await navigator.serviceWorker.getRegistration();
  if (!reg) return 'no-sw';
  const sub = await reg.pushManager.getSubscription();
  return sub ? 'subscribed' : 'not-subscribed';
};

window.Aana.enablePush = async () => {
  if (!window.Aana.pushSupported()) throw new Error('Push not supported on this browser.');
  const permission = await Notification.requestPermission();
  if (permission !== 'granted') throw new Error('Permission denied.');

  const res = await fetch('/app/api/push.vapid.php');
  const data = await res.json();
  if (!data.success || !data.public_key) throw new Error('Server not configured for push yet.');

  const reg = await navigator.serviceWorker.ready;
  const sub = await reg.pushManager.subscribe({
    userVisibleOnly: true,
    applicationServerKey: urlB64ToUint8Array(data.public_key),
  });

  const json = sub.toJSON();
  const r = await fetch('/app/api/push.subscribe.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      endpoint: json.endpoint,
      keys: json.keys,
      device_label: navigator.userAgent,
    }),
  });
  const rd = await r.json();
  if (!r.ok || !rd.success) throw new Error(rd.error || 'Could not save subscription.');
  return true;
};

// ---------- PWA install banner (mobile only, dismissible, weekly cooldown) ----------
window.Aana.mountInstallBanner = function () {
  try {
    // Skip if already running as an installed PWA.
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) return;

    // Only bug mobile users.
    const isMobile = /Android|iPhone|iPad|iPod|Opera Mini|IEMobile/i.test(navigator.userAgent);
    if (!isMobile) return;

    // Respect previous dismissals for 7 days.
    const dismissedAt = parseInt(localStorage.getItem('an_install_dismissed_at') || '0', 10);
    if (dismissedAt && (Date.now() - dismissedAt) < 7 * 86400 * 1000) return;

    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);

    const showBanner = () => {
      if (document.getElementById('an-install-banner')) return;
      const banner = document.createElement('div');
      banner.id = 'an-install-banner';
      banner.setAttribute('role', 'dialog');
      banner.style.cssText = [
        'position:fixed', 'left:0', 'right:0', 'bottom:0', 'z-index:60',
        'background:#ffffff', 'border-top:1px solid #e5e7eb',
        'box-shadow:0 -4px 20px rgba(0,0,0,0.08)',
        'padding:12px 14px', 'display:flex', 'align-items:center', 'gap:10px',
        'font-family:Inter,ui-sans-serif,system-ui'
      ].join(';');
      banner.innerHTML = [
        '<img src="/justaah-200x200.png" alt="" style="width:40px;height:40px;flex-shrink:0;border-radius:8px">',
        '<div style="flex:1;min-width:0">',
          '<div style="font-weight:600;font-size:14px;color:#1a1a2e">Pin Aana Network to your home screen</div>',
          '<div style="font-size:12px;color:#6b7280;margin-top:2px">',
            isIOS ? 'Tap Share, then "Add to Home Screen".' : 'Opens like a real app. One tap to launch.',
          '</div>',
        '</div>',
        (isIOS ? '' :
          '<button id="an-install-btn" style="background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;border:0;padding:8px 16px;border-radius:999px;font-weight:600;font-size:13px;cursor:pointer">Install</button>'),
        '<button id="an-install-close" aria-label="Dismiss" style="background:transparent;border:0;color:#9ca3af;font-size:22px;line-height:1;padding:4px 8px;cursor:pointer">&times;</button>',
      ].join('');
      document.body.appendChild(banner);

      const dismiss = () => {
        localStorage.setItem('an_install_dismissed_at', String(Date.now()));
        banner.remove();
      };
      banner.querySelector('#an-install-close').addEventListener('click', dismiss);

      const btn = banner.querySelector('#an-install-btn');
      if (btn) {
        btn.addEventListener('click', async () => {
          btn.disabled = true;
          try {
            await window.Aana.promptInstall();
          } finally {
            // Always remove the banner after a prompt attempt — the deferred
            // event is consumed either way, so clicking again would no-op.
            dismiss();
          }
        });
      }
    };

    if (isIOS) {
      // iOS Safari never fires beforeinstallprompt; just show instructions.
      showBanner();
    } else if (window.Aana.canInstall && window.Aana.canInstall()) {
      // Chrome already fired the event before we got here.
      showBanner();
    } else {
      // Wait until Chrome signals the site is installable. If it never fires
      // (install criteria not met, already installed, etc.), the banner simply
      // never appears — which is the correct UX.
      window.addEventListener('an:install-available', showBanner, { once: true });
    }
  } catch (e) { /* never break the page for a banner */ }
};

// ---------- Notifications pre-prompt banner (dismissible, weekly cooldown) ----------
// Browsers permanently remember a Block. Once that happens we can't ever
// re-ask. So we use a custom banner first, and only call requestPermission()
// if the user clicks "Turn on". "Not now" is soft (7-day cooldown); "Don't
// ask again" is permanent (until they clear site data).
window.Aana.mountNotifyBanner = async function () {
  try {
    if (document.getElementById('an-notify-banner')) return;
    if (!window.Aana.pushSupported()) return;

    // Respect previous user choices.
    const permanentSkip = localStorage.getItem('an_notify_never') === '1';
    if (permanentSkip) return;
    const dismissedAt = parseInt(localStorage.getItem('an_notify_dismissed_at') || '0', 10);
    if (dismissedAt && (Date.now() - dismissedAt) < 7 * 86400 * 1000) return;

    // Only ask when we genuinely have a choice to make.
    if (Notification.permission !== 'default') return;
    const status = await window.Aana.pushStatus();
    if (status === 'subscribed') return;

    const banner = document.createElement('div');
    banner.id = 'an-notify-banner';
    banner.setAttribute('role', 'dialog');
    banner.style.cssText = [
      'position:fixed', 'left:0', 'right:0', 'bottom:0', 'z-index:60',
      'background:#ffffff', 'border-top:1px solid #e5e7eb',
      'box-shadow:0 -4px 20px rgba(0,0,0,0.08)',
      'padding:12px 14px', 'display:flex', 'align-items:center', 'gap:10px',
      'font-family:Inter,ui-sans-serif,system-ui', 'flex-wrap:wrap'
    ].join(';');
    banner.innerHTML = [
      '<img src="/justaah-200x200.png" alt="" style="width:40px;height:40px;flex-shrink:0;border-radius:8px">',
      '<div style="flex:1;min-width:180px">',
        '<div style="font-weight:600;font-size:14px;color:#1a1a2e">Get notified on new DMs and matches</div>',
        '<div style="font-size:12px;color:#6b7280;margin-top:2px">We\'ll only ping you for direct messages and strong interest matches.</div>',
      '</div>',
      '<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">',
        '<button id="an-notify-never" style="background:transparent;border:0;color:#6b7280;font-size:12px;padding:6px 4px;cursor:pointer;text-decoration:underline">Don\'t ask again</button>',
        '<button id="an-notify-later" style="background:#f3f4f6;color:#374151;border:0;padding:8px 14px;border-radius:999px;font-weight:600;font-size:13px;cursor:pointer">Not now</button>',
        '<button id="an-notify-yes"   style="background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;border:0;padding:8px 16px;border-radius:999px;font-weight:600;font-size:13px;cursor:pointer">Turn on</button>',
      '</div>',
    ].join('');
    document.body.appendChild(banner);

    banner.querySelector('#an-notify-later').addEventListener('click', () => {
      localStorage.setItem('an_notify_dismissed_at', String(Date.now()));
      banner.remove();
    });
    banner.querySelector('#an-notify-never').addEventListener('click', () => {
      localStorage.setItem('an_notify_never', '1');
      banner.remove();
    });
    banner.querySelector('#an-notify-yes').addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      btn.disabled = true;
      btn.textContent = 'Enabling…';
      try {
        await window.Aana.enablePush();
      } catch (err) {
        // Surface denial/failure without blocking future prompts if they later
        // un-deny in browser settings. We don't set the permanent flag here.
        localStorage.setItem('an_notify_dismissed_at', String(Date.now()));
      } finally {
        banner.remove();
      }
    });
  } catch (e) { /* never break the page for a banner */ }
};

window.Aana.disablePush = async () => {
  if (!window.Aana.pushSupported()) return true;
  const reg = await navigator.serviceWorker.getRegistration();
  if (reg) {
    const sub = await reg.pushManager.getSubscription();
    if (sub) {
      try { await sub.unsubscribe(); } catch (e) { /* ignore */ }
      await fetch('/app/api/push.unsubscribe.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ endpoint: sub.endpoint }),
      });
    }
  }
  return true;
};
