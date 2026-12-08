// Mac Doctor page: draw the rings, copy the prompt, join the app waitlist.
(() => {
  const API = './api.php';

  // Rings: each arc fills to its data-pct of its own circumference.
  const arcs = document.querySelectorAll('.arc');
  const draw = () => arcs.forEach((c) => {
    const len = 2 * Math.PI * Number(c.getAttribute('r'));
    c.classList.add('on');
    c.style.strokeDasharray = `${(len * Number(c.dataset.pct)) / 100} ${len}`;
  });
  requestAnimationFrame(() => requestAnimationFrame(draw));

  // Toast
  const toast = document.getElementById('toast');
  let t;
  const say = (msg) => {
    toast.textContent = msg;
    toast.classList.add('show');
    clearTimeout(t);
    t = setTimeout(() => toast.classList.remove('show'), 2200);
  };

  // Count a copy without slowing anything down (fails quietly where there is no server).
  const count = (action) => {
    try {
      const body = new URLSearchParams({ action });
      if (!(navigator.sendBeacon && navigator.sendBeacon(API, body))) fetch(API, { method: 'POST', body, keepalive: true }).catch(() => {});
    } catch (e) { /* counting is optional */ }
  };

  // Copy the prompt
  const text = document.getElementById('promptText').textContent.trim();
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
    } catch (e) {
      const ta = document.createElement('textarea');
      ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); } catch (err) { say('Select the prompt and copy it'); ta.remove(); return; }
      ta.remove();
    }
    say('Prompt copied. Paste it into Claude Code or Codex.');
    count('copy');
  };
  document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', copy));

  // Waitlist
  const form = document.getElementById('join');
  const note = document.getElementById('joinNote');
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const email = form.email.value.trim();
    note.className = 'note';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      note.textContent = 'That email does not look right.'; note.classList.add('err'); return;
    }
    const btn = form.querySelector('button');
    btn.disabled = true;
    try {
      const res = await fetch(API, { method: 'POST', body: new URLSearchParams({ action: 'join', email, website: form.website.value }) });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || 'failed');
      note.textContent = "You're on the list. I'll email you when the app is out.";
      note.classList.add('ok');
      form.email.value = '';
    } catch (err) {
      note.textContent = 'Could not save that just now. Please try again in a minute.';
      note.classList.add('err');
    } finally {
      btn.disabled = false;
    }
  });
})();
