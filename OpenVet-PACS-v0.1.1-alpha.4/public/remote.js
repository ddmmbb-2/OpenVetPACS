(() => {
  'use strict';
  const search = document.querySelector('.remote-search form');
  if (search) search.querySelectorAll('[data-from]').forEach(b => b.addEventListener('click', () => {
    search.elements.from.value = b.dataset.from;
    search.elements.to.value = b.dataset.to;
  }));
  const result = document.querySelector('#remote-results');
  if (!result) return;
  const id = result.dataset.findId;
  const findStatus = document.querySelector('#find-status');
  const progress = document.querySelector('#import-progress');
  const msg = document.querySelector('#poll-message');
  const checks = [...result.querySelectorAll('input[name="selected[]"]')];
  const master = document.querySelector('#select-all');
  const button = document.querySelector('#import-button');
  const counter = document.querySelector('#selected-count');
  const rows = new Map([...result.querySelectorAll('[data-study-uid]')].map(r => [r.dataset.studyUid, r]));
  let submitting = false;
  const updateSelection = () => {
    const enabled = checks.filter(c => !c.disabled);
    const n = enabled.filter(c => c.checked).length;
    if (counter) counter.textContent = `已選 ${n} 筆${n > 500 ? '（最多 500 筆）' : ''}`;
    if (button) button.disabled = submitting || n === 0 || n > 500;
    if (master) { master.disabled = !enabled.length; master.checked = enabled.length > 0 && n === enabled.length; master.indeterminate = n > 0 && n < enabled.length; }
  };
  checks.forEach(c => c.addEventListener('change', updateSelection));
  if (master) master.addEventListener('change', () => {
    // Selecting all means all results, not a hidden first-500 subset.
    checks.forEach(c => { if (!c.disabled) c.checked = master.checked; });
    updateSelection();
  });
  const importForm = result.querySelector('form input[name="find_id"]')?.form;
  if (importForm) importForm.addEventListener('submit', e => {
    if (submitting || !checks.some(c => !c.disabled && c.checked) || checks.filter(c => !c.disabled && c.checked).length > 500) { e.preventDefault(); return; }
    submitting = true; updateSelection();
  });
  updateSelection();
  const pending = s => s === 'queued' || s === 'running';
  const endpoint = new URL(location.href);
  endpoint.search = new URLSearchParams({page:'remote_status', id}).toString();
  const render = items => {
    if (!progress || !items.length) return false;
    const counts = {queued:0,running:0,review:0,done:0,failed:0,interrupted:0};
    items.forEach(i => {
      if (Object.hasOwn(counts,i.status)) counts[i.status]++;
      const r = rows.get(i.uid); if (!r) return;
      const label = r.querySelector('.import-state');
      label.textContent = i.label; label.dataset.state = i.status; label.title = i.detail || '';
      const c = r.querySelector('input[name="selected[]"]');
      if (pending(i.status)) {c.checked = false; c.disabled = true;} else {c.disabled = false;}
    });
    progress.hidden = false;
    const finished = items.length - counts.queued - counts.running;
    progress.textContent = `已處理 ${finished} / ${items.length} 筆 · 待核對 ${counts.review} · 失敗／中斷 ${counts.failed+counts.interrupted}${counts.running ? ' · 匯入中' : counts.queued ? ' · 排隊中' : ''}`;
    updateSelection(); return counts.queued + counts.running > 0;
  };
  const poll = async () => {
    try {
      const r = await fetch(endpoint, {cache:'no-store', credentials:'same-origin', headers:{Accept:'application/json'}});
      if (r.status === 401) { if(findStatus) findStatus.textContent='登入已失效，請重新登入。'; if(msg){msg.hidden=false;msg.textContent='登入已失效，請重新登入。';} return; }
      if (!r.ok) throw Error('status');
      const data = await r.json();
      if(msg)msg.hidden=true;
      if (findStatus) {
        if (!pending(data.status)) { location.reload(); return; }
        findStatus.textContent = data.status==='queued'?'等待搜尋，結果將自動顯示。':'正在搜尋遠端影像，結果將自動顯示。';
        setTimeout(poll,1200); return;
      }
      if (render(data.items || [])) setTimeout(poll,1500);
    } catch(e) {
      if(findStatus)findStatus.textContent='暫時無法讀取搜尋進度，正在重試。';
      if(msg){msg.hidden=false;msg.textContent='暫時無法讀取匯入進度，正在重試。';}
      setTimeout(poll,4000);
    }
  };
  if(findStatus || (progress && !progress.hidden)) poll();
})();
