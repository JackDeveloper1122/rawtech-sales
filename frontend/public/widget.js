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
      '*{box-sizing:border-box;font-family:"Helvetica Neue",Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased}' +
      '.launch{position:fixed;right:14px;bottom:14px;height:46px;padding:0 20px 0 16px;border:0;border-radius:999px;cursor:pointer;background:' + color + ';color:#fff;box-shadow:0 2px 10px rgba(0,0,0,.22);display:flex;align-items:center;gap:8px;font-size:15px;font-weight:700;letter-spacing:.3px}' +
      '.launch svg{width:20px;height:20px}' +
      '.badge{min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#fff;color:' + color + ';font-size:11px;font-weight:700;line-height:18px;text-align:center}' +
      '.teaser{position:fixed;right:14px;bottom:70px;width:290px;background:#fff;color:#2f3941;padding:12px 30px 12px 12px;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.2);font-size:13.5px;line-height:1.45;cursor:pointer;display:flex;gap:10px;animation:up .25s ease}' +
      '.teaser b{display:block;font-size:13.5px;margin-bottom:2px}' +
      '.teaser .x{position:absolute;top:4px;right:6px;border:0;background:none;color:#87929d;font-size:18px;cursor:pointer;line-height:1}' +
      '.panel{position:fixed;right:14px;bottom:14px;width:342px;height:min(540px,calc(100vh - 28px));background:#fff;border-radius:8px;box-shadow:0 4px 24px rgba(0,0,0,.28);display:flex;flex-direction:column;overflow:hidden;animation:up .2s ease}' +
      '.panel.big{width:min(480px,calc(100vw - 28px));height:calc(100vh - 28px)}' +
      '@keyframes up{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}' +
      '.head{background:' + color + ';color:#fff;height:44px;display:flex;align-items:center;justify-content:center;position:relative;flex:none}' +
      '.head b{font-size:15px;font-weight:700}' +
      '.hbtns{position:absolute;right:6px;top:0;height:44px;display:flex;align-items:center;gap:2px}' +
      '.icon{border:0;background:none;color:#fff;width:30px;height:30px;border-radius:4px;cursor:pointer;display:flex;align-items:center;justify-content:center}' +
      '.icon:hover{background:rgba(255,255,255,.18)}.icon svg{width:16px;height:16px}' +
      '.agentbar{display:flex;align-items:center;gap:12px;padding:12px 16px;background:#fff;box-shadow:0 2px 6px rgba(0,0,0,.12);position:relative;z-index:1;flex:none}' +
      '.av{width:40px;height:40px;border-radius:50%;background:#87929d;color:#fff;display:flex;align-items:center;justify-content:center;flex:none}' +
      '.av svg{width:22px;height:22px}' +
      '.who b{display:block;font-size:15px;font-weight:700;color:#2f3941;line-height:1.3}.who span{font-size:14px;color:#68737d;line-height:1.3}' +
      '.list{flex:1;overflow-y:auto;padding:16px 20px 8px;background:#fff;display:flex;flex-direction:column;gap:6px}' +
      '.row{display:flex;flex-direction:column;max-width:78%;position:relative}' +
      '.row.agent{padding-left:40px;max-width:86%}' +
      '.pav{position:absolute;left:0;bottom:21px;width:30px;height:30px;border-radius:50%;background:#87929d;color:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden}.pav svg{width:24px;height:24px;margin-top:6px}' +
      '.row.me{align-self:flex-end;align-items:flex-end}.row.agent{align-self:flex-start}' +
      '.nm{font-size:12px;color:#68737d;margin:8px 2px 3px}' +
      '.b{padding:9px 13px;border-radius:14px;font-size:14px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word;overflow-wrap:anywhere}' +
      '.agent .b{background:#ebeced;color:#2f3941}' +
      '.me .b{background:' + color + ';color:#fff}' +
      '.me .b a{color:#fff}.agent .b a{color:' + color + '}' +
      '.meta{font-size:11px;color:#87929d;margin:3px 2px 5px}' +
      '.pending .b{opacity:.6}' +
      '.typing{align-self:flex-start;margin-left:40px;background:#ebeced;border-radius:14px;padding:11px 13px;display:flex;gap:4px;margin-top:6px}' +
      '.typing i{width:6px;height:6px;border-radius:50%;background:#87929d;animation:dot 1.2s infinite}' +
      '.typing i:nth-child(2){animation-delay:.15s}.typing i:nth-child(3){animation-delay:.3s}' +
      '@keyframes dot{0%,60%,100%{opacity:.35}30%{opacity:1}}' +
      '.ended{align-self:center;font-size:12px;color:#87929d;margin:10px 0}' +
      '.err{font-size:12px;color:#cc3340;padding:6px 20px;flex:none}' +
      '.compose{padding:8px 20px 0;flex:none}' +
      'textarea{display:block;width:100%;resize:none;border:1px solid #d8dcde;border-radius:4px;padding:10px 12px;font-size:14px;line-height:1.4;height:76px;outline:none;color:#2f3941;background:#fff}' +
      'textarea:focus{border-color:' + color + ';box-shadow:0 0 0 1px ' + color + '}' +
      'textarea::placeholder{color:#87929d}' +
      '.foot{height:42px;padding:0 14px 0 20px;display:flex;align-items:center;justify-content:space-between;flex:none}' +
      '.foot .brand{font-size:12px;color:#87929d;font-weight:500;letter-spacing:.2px}.foot .brand b{color:#68737d;font-weight:700}' +
      '.tools{display:flex;gap:4px;position:relative}' +
      '.tool{border:0;background:none;color:#68737d;width:30px;height:28px;border-radius:4px;cursor:pointer;display:flex;align-items:center;justify-content:center}' +
      '.tool:hover,.tool.on{background:#e9ebed;color:#2f3941}.tool svg{width:18px;height:18px}' +
      '.menu{position:absolute;right:0;bottom:34px;background:#fff;border-radius:6px;box-shadow:0 4px 16px rgba(0,0,0,.2);padding:4px 0;min-width:150px}' +
      '.menu button{display:block;width:100%;text-align:left;border:0;background:none;padding:9px 14px;font-size:14px;color:#2f3941;cursor:pointer}' +
      '.menu button:hover{background:#f3f4f5}' +
      '.hidden{display:none!important}' +
      '@media (max-width:480px){.panel,.panel.big{right:0;bottom:0;width:100vw;height:100%;border-radius:0}.teaser{right:10px;left:10px;width:auto}.hbtns .pop{display:none}}';
  }

  var ICON_CHAT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>';
  var ICON_DOWN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>';
  var ICON_POP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17L17 7M9 7h8v8"/></svg>';
  var ICON_EXIT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h5v16h-5M10 8l-4 4 4 4M6 12h10"/></svg>';
  var ICON_MORE = '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>';
  var ICON_MIN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M5 12h14"/></svg>';
  var ICON_BELL = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 5.2c-3.9 0-7 3.1-7 7v3.3h14v-3.3c0-3.9-3.1-7-7-7zm-1.2-2.2h2.4v1.6h-2.4zM3.5 17h17v1.8h-17z"/></svg>';
  var ICON_PERSON = '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8.5" r="4.2"/><path d="M3.8 21c.6-4.3 4-7 8.2-7s7.6 2.7 8.2 7z"/></svg>';
  var ICON_SEND = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>';

  function h(tag, cls, html) { var n = document.createElement(tag); if (cls) n.className = cls; if (html != null) n.innerHTML = html; return n; }

  function build() {
    var c = state.cfg;
    var style = document.createElement('style');
    style.textContent = css(c.color);
    root.appendChild(style);

    el.launch = h('button', 'launch', ICON_CHAT + '<span>Chat</span>');
    el.launch.setAttribute('aria-label', c.header);
    el.badge = h('span', 'badge hidden');
    el.launch.appendChild(el.badge);
    el.launch.onclick = function () { toggle(!state.open); };

    el.teaser = h('div', 'teaser hidden');
    el.teaser.setAttribute('role', 'button');
    var tav = h('div', 'av'); tav.textContent = (c.agent || '?').charAt(0); tav.style.background = c.color;
    var tw = h('div'); var tb = h('b'); tb.textContent = c.agent; var tt = h('span'); tt.textContent = noEmoji(c.teaser);
    tw.appendChild(tb); tw.appendChild(tt);
    var tx = h('button', 'x', '&times;'); tx.setAttribute('aria-label', 'Dismiss');
    tx.onclick = function (e) { e.stopPropagation(); hideTeaser(true); };
    el.teaser.appendChild(tx); el.teaser.appendChild(tav); el.teaser.appendChild(tw);
    el.teaser.onclick = function () { toggle(true); };

    el.panel = h('div', 'panel hidden');
    el.panel.setAttribute('role', 'dialog');
    el.panel.setAttribute('aria-label', c.header);
    var head = h('div', 'head');
    var ht = h('b'); ht.textContent = c.header;
    var hb = h('div', 'hbtns');
    var pop = h('button', 'icon pop', ICON_POP); pop.setAttribute('aria-label', 'Expand chat');
    pop.onclick = function () { el.panel.classList.toggle('big'); };
    var min = h('button', 'icon', ICON_MIN); min.setAttribute('aria-label', 'Minimize chat');
    min.onclick = function () { toggle(false); };
    hb.appendChild(pop); hb.appendChild(min);
    head.appendChild(ht); head.appendChild(hb);

    var bar = h('div', 'agentbar');
    el.av = h('div', 'av');
    var who = h('div', 'who'); el.barTitle = h('b'); el.barSub = h('span');
    who.appendChild(el.barTitle); who.appendChild(el.barSub);
    bar.appendChild(el.av); bar.appendChild(who);

    el.list = h('div', 'list'); el.list.setAttribute('aria-live', 'polite');
    el.err = h('div', 'err hidden');
    var compose = h('div', 'compose');
    el.input = document.createElement('textarea');
    el.input.placeholder = c.placeholder; el.input.maxLength = 2000;
    el.input.setAttribute('aria-label', 'Type a message');
    el.input.oninput = function () {};
    el.input.onkeydown = function (e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); return; }
      state.lastKey = Date.now(); // so follow-ups never interrupt someone who's typing
    };
    compose.appendChild(el.input);

    var foot = h('div', 'foot');
    var brandName = h('span', 'brand'); brandName.appendChild(document.createTextNode('Powered by ')); var bn = h('b', ''); bn.textContent = c.brand; brandName.appendChild(bn);
    var tools = h('div', 'tools');
    var end = h('button', 'tool', ICON_EXIT); end.setAttribute('aria-label', 'End chat'); end.title = 'End chat';
    end.onclick = endChat;
    var more = h('button', 'tool', ICON_MORE); more.setAttribute('aria-label', 'Options'); more.title = 'Options';
    el.menu = h('div', 'menu hidden');
    var mEnd = h('button'); mEnd.textContent = 'End chat'; mEnd.onclick = function () { el.menu.classList.add('hidden'); endChat(); };
    var mSize = h('button'); mSize.textContent = 'Expand window'; mSize.onclick = function () { el.menu.classList.add('hidden'); el.panel.classList.toggle('big'); };
    el.menu.appendChild(mSize); el.menu.appendChild(mEnd);
    more.onclick = function (e) { e.stopPropagation(); el.menu.classList.toggle('hidden'); more.classList.toggle('on', !el.menu.classList.contains('hidden')); };
    root.addEventListener('click', function () { el.menu.classList.add('hidden'); more.classList.remove('on'); });
    tools.appendChild(end); tools.appendChild(more); tools.appendChild(el.menu);
    foot.appendChild(brandName); foot.appendChild(tools);

    el.panel.appendChild(head); el.panel.appendChild(bar); el.panel.appendChild(el.list); el.panel.appendChild(el.err); el.panel.appendChild(compose); el.panel.appendChild(foot);
    root.appendChild(el.panel); root.appendChild(el.launch);
    document.body.appendChild(host);
  }

  /** Like Zendesk: grey avatar with a bell, "Senior Consultant" over "Customer Support". */
  function renderBar() {
    var c = state.cfg;
    el.barTitle.textContent = c.bar_title || 'Senior Consultant';
    el.barSub.textContent = c.bar_subtitle || 'Customer Support';
    if (!el.av.firstChild) el.av.innerHTML = ICON_BELL;
  }

  /** Before the first message: the two welcome lines, revealed once with typing in between. */
  function welcome() {
    var c = state.cfg, all = [c.greeting, c.greeting2].filter(Boolean);
    var n = sess('welcomed') ? all.length : (state.welcomeShown || 0);
    if (sess('welcomed')) { all = all.concat((c.idle || []).slice(0, idleShown())); n = all.length; }
    return all.slice(0, n).map(function (t, i) { return { id: 'greet' + i, from: 'agent', name: c.agent, text: t, at: state.welcomeAt || new Date().toISOString() }; });
  }

  function idleShown() { return parseInt(sess('idle') || '0', 10) || 0; }

  /** Visitor quiet after the welcome: a follow-up at 60s, another 2 minutes later, then stop. */
  function idleLater() {
    clearTimeout(state.idleTimer);
    var lines = state.cfg.idle || [], n = idleShown();
    if (state.messages.length || n >= lines.length) return;
    state.idleTimer = setTimeout(function () {
      if (state.messages.length || document.hidden) { if (document.hidden && !state.messages.length) idleLater(); return; }
      state.typing = true; state.welcoming = true; render();
      setTimeout(function () {
        state.typing = false; state.welcoming = false;
        if (state.messages.length) { render(); return; }
        sess('idle', String(n + 1)); state.forceScroll = true; render();
        if (!state.open) setUnread(state.unread + 1);
        idleLater();
      }, 1800);
    }, n === 0 ? 60000 : 120000);
  }

  function playWelcome() {
    if (sess('welcomed')) { idleLater(); }
    if (sess('welcomed') || state.messages.length || state.welcoming) return;
    state.welcoming = true; state.welcomeAt = new Date().toISOString();
    var total = [state.cfg.greeting, state.cfg.greeting2].filter(Boolean).length, i = 0;
    (function next() {
      if (state.messages.length || i >= total) { state.typing = false; state.welcoming = false; sess('welcomed', '1'); render(); idleLater(); return; }
      state.typing = true; render();
      setTimeout(function () { state.typing = false; i++; state.welcomeShown = i; state.forceScroll = true; render(); setTimeout(next, 700); }, i === 0 ? 1200 : 1800);
    })();
  }

  function endChat() {
    if (!state.token || !state.messages.length) { toggle(false); return; }
    call('/end', { token: state.token }).catch(function () {}).then(function () {
      state.messages = []; state.lastId = 0; state.typing = false; state.ended = true;
      render(); toggle(false);
    });
  }

  /** Text with links, **bold** and ~~struck~~ prices (used for plan cards). Never HTML from the server. */
  function linkify(node, text) {
    var parts = String(text).split(/(\*\*[^*\n]+\*\*|~~[^~\n]+~~)/g);
    for (var i = 0; i < parts.length; i++) {
      var p = parts[i];
      if (!p) continue;
      if (/^\*\*[^*]+\*\*$/.test(p)) { var b = document.createElement('b'); b.textContent = p.slice(2, -2); node.appendChild(b); }
      else if (/^~~[^~]+~~$/.test(p)) { var st = document.createElement('s'); st.textContent = p.slice(2, -2); st.style.opacity = '.6'; node.appendChild(st); }
      else links(node, p);
    }
  }

  function links(node, text) {
    var re = /(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g, last = 0, m;
    while ((m = re.exec(text))) {
      if (m.index > last) node.appendChild(document.createTextNode(text.slice(last, m.index)));
      var a = document.createElement('a'); a.href = m[1]; a.textContent = m[1]; a.target = '_blank'; a.rel = 'noopener noreferrer';
      node.appendChild(a); last = m.index + m[1].length;
    }
    if (last < text.length) node.appendChild(document.createTextNode(text.slice(last)));
  }

  function noEmoji(t) {
    try { return String(t).replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}]/gu, '').replace(/ {2,}/g, ' ').trim(); } catch (e) { return t; }
  }

  function time(iso) {
    try { return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); } catch (e) { return ''; }
  }

  function render() {
    renderBar();
    var list = el.list;
    var nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
    list.innerHTML = '';
    var msgs = state.messages.length ? state.messages : welcome();
    msgs.forEach(function (m, i) {
      var row = h('div', 'row ' + m.from + (m.pending ? ' pending' : ''));
      var prev = msgs[i - 1];
      if (m.from === 'agent' && (!prev || prev.from !== 'agent')) {
        var nm = h('div', 'nm'); nm.textContent = m.name || state.cfg.agent; row.appendChild(nm);
      }
      var b = h('div', 'b'); linkify(b, noEmoji(m.text)); row.appendChild(b);
      var next = msgs[i + 1];
      if (m.from === 'agent' && (!next || next.from !== 'agent') && !(state.typing && i === msgs.length - 1)) {
        row.appendChild(h('div', 'pav', ICON_PERSON));
      }
      if (!next || next.from !== m.from) {
        var meta = h('div', 'meta'); meta.textContent = m.pending ? 'Sending...' : time(m.at);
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

  function toggle(open, auto) {
    state.open = open;
    sess('open', open ? '1' : '0');
    el.panel.classList.toggle('hidden', !open);
    el.launch.classList.toggle('up', open);
    el.launch.classList.toggle('hidden', open);
    if (open) {
      hideTeaser(true); setUnread(0); state.forceScroll = true; render(); playWelcome();
      if (!auto) setTimeout(function () { try { el.input.focus({ preventScroll: true }); } catch (e) { el.input.focus(); } }, 50);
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
    el.input.value = '';
    state.messages.push({ id: 'tmp' + Date.now(), from: 'me', text: text, at: new Date().toISOString(), pending: true });
    state.forceScroll = true; render(); showError('');
    clearTimeout(state.idleTimer);
    call('/messages', { token: state.token, text: text, after: state.lastId, idle_shown: idleShown() })
      .then(function (d) { merge(d.messages); state.typing = !!d.typing; render(); })
      .catch(function (e) {
        state.messages = state.messages.filter(function (m) { return !(m.pending && m.text === text); });
        el.input.value = text; render();
        if (e.status === 401) return restart();
        showError(e.status === 429 ? 'You are sending messages very quickly. Please wait a moment.' : 'Message not sent. Check your connection and try again.');
      })
      .then(function () { state.sending = false; schedule(1500); });
  }

  function poll() {
    if (!state.token) return;
    var typingNow = !!(state.lastKey && Date.now() - state.lastKey < 6000 && el.input && el.input.value.trim());
    call('/poll', { token: state.token, after: state.lastId, typing: typingNow })
      .then(function (d) {
        state.failed = 0;
        var fresh = merge(d.messages);
        var wasTyping = state.typing;
        if (!state.welcoming) state.typing = !!d.typing;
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
      // No chat yet: just check in every 30s so the team sees the visitor online.
      ms = document.hidden ? 30000 : state.open ? (state.typing ? 1500 : 2500) : (hasChat ? 10000 : 30000);
      if (state.failed) ms = Math.min(60000, ms * Math.pow(2, state.failed));
    }
    state.timer = setTimeout(poll, ms);
  }

  function restart() {
    store('token', ''); state.token = null; state.messages = []; state.lastId = 0;
    return start(true);
  }

  function pageBody(extra) {
    var tz = ''; try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { /* old browser */ }
    var b = { token: state.token, page: location.href, title: document.title, referrer: document.referrer, tz: tz };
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
        var mobile = window.matchMedia ? window.matchMedia('(max-width: 480px)').matches : window.innerWidth <= 480;
        if (sess('open') === '1' || script.getAttribute('data-open') === 'true') toggle(true, true);
        else if (sess('open') === '0') schedule();
        else if (!mobile) toggle(true, true);
        else {
          schedule();
          state.teaserTimer = setTimeout(function () { if (!state.open && sess('open') !== '0') toggle(true, true); }, 20000);
        }
      })
      .catch(function (e) {
        // Stay invisible to visitors, but tell the site owner why in the console.
        if (window.console && console.warn) {
          var why = e && e.status === 403 ? 'this site (' + location.hostname + ') is not one of the brand\'s domains. Add it under Brands > Edit > Other domains, or test with the brand\'s test link.'
            : e && e.status === 404 ? 'this brand is paused or the key "' + KEY + '" is wrong.'
            : 'could not reach the chat server.';
          console.warn('[Rawtech chat] Chat not shown: ' + why);
        }
      });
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
