/*!
 * Rawtech Sales chat widget.
 * <script src="https://rt-sales.websitedemolink.xyz/widget.js" data-brand="BRAND_KEY" async></script>
 * Optional: data-api="https://api.example.com" data-open="true"
 */
(function () {
  'use strict';
  if (window.__rtChatLoaded) return;
  window.__rtChatLoaded = true;

  var DEFAULT_API = 'https://rt-sales-api.websitedemolink.xyz';
  var script = document.currentScript || (function () {
    var s = document.querySelectorAll('script[data-brand]');
    return s[s.length - 1];
  })();
  if (!script) return;
  var KEY = script.getAttribute('data-brand');
  if (!KEY) return;
  var API = (script.getAttribute('data-api') || DEFAULT_API).replace(/\/+$/, '') + '/w/' + encodeURIComponent(KEY);
  var STORE = 'rtchat_' + KEY;
  var startedAt = Date.now();

  var state = {
    token: null, cfg: null, messages: [], lastId: 0, typing: false, open: false,
    unread: 0, sending: false, timer: null, teaserTimer: null, failed: 0
  };

  function store(k, v) { try { if (v === undefined) return localStorage.getItem(STORE + k); localStorage.setItem(STORE + k, v); } catch (e) { return null; } }
  function sess(k, v) { try { if (v === undefined) return sessionStorage.getItem(STORE + k); sessionStorage.setItem(STORE + k, v); } catch (e) { return null; } }

  function call(path, body) {
    return fetch(API + path, {
      method: body ? 'POST' : 'GET',
      headers: body ? { 'Content-Type': 'text/plain;charset=UTF-8' } : {},
      body: body ? JSON.stringify(body) : undefined,
      credentials: 'omit',
      keepalive: path === '/page'
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (data) {
        if (!r.ok) { var e = new Error(data.message || ('HTTP ' + r.status)); e.status = r.status; throw e; }
        return data;
      });
    });
  }

  // ── UI ──────────────────────────────────────────────────────────────
  var host = document.createElement('div');
  host.id = 'rt-chat';
  host.style.cssText = 'position:fixed;z-index:2147483000;bottom:0;right:0;width:0;height:0;';
  var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;
  var el = {};

  function css(color) {
    return '' +
      ':host{all:initial}' +
      '*{box-sizing:border-box;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}' +
      '.launch{position:fixed;right:20px;bottom:20px;width:60px;height:60px;border-radius:50%;border:0;cursor:pointer;background:' + color + ';color:#fff;box-shadow:0 6px 24px rgba(0,0,0,.22);display:flex;align-items:center;justify-content:center;transition:transform .15s}' +
      '.launch:hover{transform:scale(1.05)}' +
      '.launch svg{width:28px;height:28px}' +
      '.badge{position:absolute;top:-2px;right:-2px;min-width:20px;height:20px;padding:0 6px;border-radius:10px;background:#E5484D;color:#fff;font-size:12px;font-weight:600;line-height:20px;text-align:center}' +
      '.teaser{position:fixed;right:20px;bottom:92px;max-width:280px;background:#fff;color:#1d1d1f;padding:14px 34px 14px 16px;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.18);font-size:14px;line-height:1.45;cursor:pointer;animation:up .25s ease}' +
      '.teaser b{display:block;font-size:13px;margin-bottom:3px}' +
      '.teaser .x{position:absolute;top:6px;right:8px;border:0;background:none;color:#888;font-size:18px;cursor:pointer;line-height:1}' +
      '.panel{position:fixed;right:20px;bottom:92px;width:370px;height:min(600px,calc(100vh - 120px));background:#fff;border-radius:16px;box-shadow:0 12px 48px rgba(0,0,0,.24);display:flex;flex-direction:column;overflow:hidden;animation:up .2s ease}' +
      '@keyframes up{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}' +
      '.head{background:' + color + ';color:#fff;padding:14px 14px 14px 16px;display:flex;align-items:center;gap:12px}' +
      '.av{position:relative;width:40px;height:40px;border-radius:50%;background:rgba(255,255,255,.22);display:flex;align-items:center;justify-content:center;font-weight:600;font-size:16px;flex:none}' +
      '.av i{position:absolute;right:0;bottom:0;width:11px;height:11px;border-radius:50%;background:#30D158;border:2px solid ' + color + '}' +
      '.who{flex:1;min-width:0}.who b{display:block;font-size:15px}.who span{font-size:12px;opacity:.85}' +
      '.icon{border:0;background:rgba(255,255,255,.15);color:#fff;width:30px;height:30px;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;flex:none}' +
      '.icon:hover{background:rgba(255,255,255,.28)}.icon svg{width:16px;height:16px}' +
      '.about{background:#F4F6F8;color:#3a3f45;font-size:12.5px;line-height:1.5;padding:10px 14px;border-bottom:1px solid #E6E9EC}' +
      '.list{flex:1;overflow-y:auto;padding:16px 14px;background:#FAFBFC;display:flex;flex-direction:column;gap:6px}' +
      '.row{display:flex;flex-direction:column;max-width:82%}' +
      '.row.me{align-self:flex-end;align-items:flex-end}.row.agent{align-self:flex-start}' +
      '.b{padding:9px 13px;border-radius:16px;font-size:14px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word;overflow-wrap:anywhere}' +
      '.agent .b{background:#fff;color:#1d1d1f;border:1px solid #E6E9EC;border-bottom-left-radius:5px}' +
      '.me .b{background:' + color + ';color:#fff;border-bottom-right-radius:5px}' +
      '.me .b a{color:#fff}.agent .b a{color:' + color + '}' +
      '.meta{font-size:11px;color:#8A9096;margin:3px 4px 4px}' +
      '.pending .b{opacity:.65}' +
      '.typing{align-self:flex-start;background:#fff;border:1px solid #E6E9EC;border-radius:16px;border-bottom-left-radius:5px;padding:12px 14px;display:flex;gap:4px}' +
      '.typing i{width:7px;height:7px;border-radius:50%;background:#9AA0A6;animation:dot 1.2s infinite}' +
      '.typing i:nth-child(2){animation-delay:.15s}.typing i:nth-child(3){animation-delay:.3s}' +
      '@keyframes dot{0%,60%,100%{opacity:.35;transform:none}30%{opacity:1;transform:translateY(-3px)}}' +
      '.err{font-size:12px;color:#C0392B;padding:6px 14px;background:#FFF5F5}' +
      '.foot{display:flex;gap:8px;align-items:flex-end;padding:10px 12px;border-top:1px solid #E6E9EC;background:#fff}' +
      'textarea{flex:1;resize:none;border:1px solid #D9DDE1;border-radius:12px;padding:10px 12px;font-size:14px;line-height:1.4;max-height:110px;min-height:42px;outline:none;color:#1d1d1f}' +
      'textarea:focus{border-color:' + color + '}' +
      '.send{width:42px;height:42px;border:0;border-radius:12px;background:' + color + ';color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;flex:none}' +
      '.send:disabled{opacity:.45;cursor:default}.send svg{width:18px;height:18px}' +
      '.hidden{display:none!important}' +
      '@media (max-width:480px){.panel{right:0;bottom:0;width:100vw;height:100%;border-radius:0}.launch.up{display:none}.teaser{right:12px;left:12px;max-width:none}}';
  }

  var ICON_CHAT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>';
  var ICON_DOWN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>';
  var ICON_INFO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>';
  var ICON_SEND = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>';

  function h(tag, cls, html) { var n = document.createElement(tag); if (cls) n.className = cls; if (html != null) n.innerHTML = html; return n; }

  function build() {
    var c = state.cfg;
    var style = document.createElement('style');
    style.textContent = css(c.color);
    root.appendChild(style);

    el.launch = h('button', 'launch', ICON_CHAT);
    el.launch.setAttribute('aria-label', 'Chat with ' + c.agent);
    el.badge = h('span', 'badge hidden');
    el.launch.appendChild(el.badge);
    el.launch.onclick = function () { toggle(!state.open); };

    el.teaser = h('div', 'teaser hidden');
    el.teaser.setAttribute('role', 'button');
    var tb = h('b'); tb.textContent = c.agent + ' · ' + c.brand;
    var tt = h('span'); tt.textContent = c.teaser;
    var tx = h('button', 'x', '&times;'); tx.setAttribute('aria-label', 'Dismiss');
    tx.onclick = function (e) { e.stopPropagation(); hideTeaser(true); };
    el.teaser.appendChild(tx); el.teaser.appendChild(tb); el.teaser.appendChild(tt);
    el.teaser.onclick = function () { toggle(true); };

    el.panel = h('div', 'panel hidden');
    el.panel.setAttribute('role', 'dialog');
    el.panel.setAttribute('aria-label', 'Chat with ' + c.agent);
    var head = h('div', 'head');
    var av = h('div', 'av'); av.textContent = (c.agent || '?').charAt(0); av.appendChild(h('i'));
    var who = h('div', 'who'); var wn = h('b'); wn.textContent = c.agent; var ws = h('span'); ws.textContent = c.brand + ' · Online';
    who.appendChild(wn); who.appendChild(ws);
    var info = h('button', 'icon', ICON_INFO); info.setAttribute('aria-label', 'About this chat');
    var min = h('button', 'icon', ICON_DOWN); min.setAttribute('aria-label', 'Minimise chat');
    min.onclick = function () { toggle(false); };
    head.appendChild(av); head.appendChild(who); head.appendChild(info); head.appendChild(min);

    el.about = h('div', 'about hidden'); el.about.textContent = c.about_ai;
    info.onclick = function () { el.about.classList.toggle('hidden'); };

    el.list = h('div', 'list'); el.list.setAttribute('aria-live', 'polite');
    el.err = h('div', 'err hidden');
    var foot = h('div', 'foot');
    el.input = document.createElement('textarea');
    el.input.rows = 1; el.input.placeholder = c.placeholder; el.input.maxLength = 2000;
    el.input.setAttribute('aria-label', 'Message');
    el.send = h('button', 'send', ICON_SEND); el.send.setAttribute('aria-label', 'Send'); el.send.disabled = true;
    el.input.oninput = function () {
      el.send.disabled = !el.input.value.trim();
      el.input.style.height = 'auto'; el.input.style.height = Math.min(110, el.input.scrollHeight) + 'px';
    };
    el.input.onkeydown = function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } };
    el.send.onclick = send;
    foot.appendChild(el.input); foot.appendChild(el.send);

    el.panel.appendChild(head); el.panel.appendChild(el.about); el.panel.appendChild(el.list); el.panel.appendChild(el.err); el.panel.appendChild(foot);
    root.appendChild(el.panel); root.appendChild(el.teaser); root.appendChild(el.launch);
    document.body.appendChild(host);
  }

  function linkify(node, text) {
    var re = /(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g, last = 0, m;
    while ((m = re.exec(text))) {
      if (m.index > last) node.appendChild(document.createTextNode(text.slice(last, m.index)));
      var a = document.createElement('a'); a.href = m[1]; a.textContent = m[1]; a.target = '_blank'; a.rel = 'noopener noreferrer';
      node.appendChild(a); last = m.index + m[1].length;
    }
    if (last < text.length) node.appendChild(document.createTextNode(text.slice(last)));
  }

  function time(iso) {
    try { return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); } catch (e) { return ''; }
  }

  function render() {
    var list = el.list;
    var nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
    list.innerHTML = '';
    var msgs = state.messages.length ? state.messages : [{ id: 'greet', from: 'agent', name: state.cfg.agent, text: state.cfg.greeting, at: new Date().toISOString() }];
    msgs.forEach(function (m, i) {
      var row = h('div', 'row ' + m.from + (m.pending ? ' pending' : ''));
      var b = h('div', 'b'); linkify(b, m.text); row.appendChild(b);
      var next = msgs[i + 1];
      if (!next || next.from !== m.from) {
        var meta = h('div', 'meta'); meta.textContent = (m.from === 'agent' ? (m.name || state.cfg.agent) + ' · ' : '') + (m.pending ? 'Sending…' : time(m.at));
        row.appendChild(meta);
      }
      list.appendChild(row);
    });
    if (state.typing) { var t = h('div', 'typing', '<i></i><i></i><i></i>'); t.setAttribute('aria-label', state.cfg.agent + ' is typing'); list.appendChild(t); }
    if (nearBottom || state.forceScroll) { list.scrollTop = list.scrollHeight; state.forceScroll = false; }
  }

  function setUnread(n) {
    state.unread = n;
    el.badge.textContent = n > 9 ? '9+' : String(n);
    el.badge.classList.toggle('hidden', !n || state.open);
  }

  function showError(text) {
    el.err.textContent = text || '';
    el.err.classList.toggle('hidden', !text);
  }

  function merge(incoming) {
    if (!incoming || !incoming.length) return 0;
    var fresh = 0;
    state.messages = state.messages.filter(function (m) { return !m.pending || !incoming.some(function (x) { return x.from === 'me' && x.text === m.text; }); });
    incoming.forEach(function (m) {
      if (state.messages.some(function (x) { return x.id === m.id; })) return;
      state.messages.push(m);
      if (m.id > state.lastId) state.lastId = m.id;
      if (m.from === 'agent') fresh++;
    });
    state.messages.sort(function (a, b) { return a.pending ? 1 : b.pending ? -1 : a.id - b.id; });
    return fresh;
  }

  function toggle(open) {
    state.open = open;
    sess('open', open ? '1' : '0');
    el.panel.classList.toggle('hidden', !open);
    el.launch.classList.toggle('up', open);
    el.launch.innerHTML = open ? ICON_DOWN : ICON_CHAT; el.launch.appendChild(el.badge);
    if (open) {
      hideTeaser(true); setUnread(0); state.forceScroll = true; render();
      setTimeout(function () { try { el.input.focus({ preventScroll: true }); } catch (e) { el.input.focus(); } }, 50);
    }
    schedule(open ? 300 : null);
  }

  function hideTeaser(forever) {
    clearTimeout(state.teaserTimer);
    el.teaser.classList.add('hidden');
    if (forever) sess('teased', '1');
  }

  function send() {
    var text = el.input.value.trim();
    if (!text || state.sending) return;
    state.sending = true;
    el.input.value = ''; el.input.oninput();
    state.messages.push({ id: 'tmp' + Date.now(), from: 'me', text: text, at: new Date().toISOString(), pending: true });
    state.forceScroll = true; render(); showError('');
    call('/messages', { token: state.token, text: text, after: state.lastId })
      .then(function (d) { merge(d.messages); state.typing = !!d.typing; render(); })
      .catch(function (e) {
        state.messages = state.messages.filter(function (m) { return !(m.pending && m.text === text); });
        el.input.value = text; el.input.oninput(); render();
        if (e.status === 401) return restart();
        showError(e.status === 429 ? 'You are sending messages very quickly. Please wait a moment.' : 'Message not sent. Check your connection and try again.');
      })
      .then(function () { state.sending = false; schedule(1500); });
  }

  function poll() {
    if (!state.token) return;
    call('/poll', { token: state.token, after: state.lastId })
      .then(function (d) {
        state.failed = 0;
        var fresh = merge(d.messages);
        var wasTyping = state.typing;
        state.typing = !!d.typing;
        if (fresh && !state.open) setUnread(state.unread + fresh);
        if (fresh || wasTyping !== state.typing) render();
        showError('');
      })
      .catch(function (e) {
        if (e.status === 401) return restart();
        state.failed++;
      })
      .then(function () { schedule(); });
  }

  function schedule(ms) {
    clearTimeout(state.timer);
    if (ms == null) {
      var hasChat = state.messages.length > 0;
      if (!hasChat && !state.open) return; // nothing to watch yet
      ms = document.hidden ? 20000 : state.open ? (state.typing ? 1500 : 2500) : 10000;
      if (state.failed) ms = Math.min(60000, ms * Math.pow(2, state.failed));
    }
    state.timer = setTimeout(poll, ms);
  }

  function restart() {
    store('token', ''); state.token = null; state.messages = []; state.lastId = 0;
    return start(true);
  }

  function pageBody(extra) {
    var b = { token: state.token, page: location.href, title: document.title, referrer: document.referrer };
    for (var k in extra) b[k] = extra[k];
    return b;
  }

  function start(again) {
    return call('/session', pageBody({ token: store('token') || null }))
      .then(function (d) {
        if (d.token) store('token', d.token);
        state.token = d.token || store('token');
        state.cfg = d;
        if (!again) build();
        merge(d.messages || []);
        state.typing = !!d.typing;
        render();
        if (sess('open') === '1' || script.getAttribute('data-open') === 'true') toggle(true);
        else {
          schedule();
          if (!sess('teased') && !state.messages.length) {
            state.teaserTimer = setTimeout(function () { if (!state.open) el.teaser.classList.remove('hidden'); }, 7000);
          }
        }
      })
      .catch(function () { /* brand paused or not allowed on this site: stay invisible */ });
  }

  // Time on page, sent when the visitor leaves.
  function leave() {
    if (!state.token) return;
    var body = JSON.stringify(pageBody({ seconds: Math.round((Date.now() - startedAt) / 1000) }));
    startedAt = Date.now();
    try {
      if (navigator.sendBeacon) navigator.sendBeacon(API + '/page', new Blob([body], { type: 'text/plain;charset=UTF-8' }));
    } catch (e) { /* ignore */ }
  }
  window.addEventListener('pagehide', leave);
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) leave(); else if (state.token) schedule(500);
  });

  function boot() { start(false); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
