// Tells a Market Official when the server PC has finished checking a cow, on every page of the dashboard.
(() => {
  const box = document.getElementById('readyCows');
  const list = document.querySelector('[data-cow-list]');
  const open = new URLSearchParams(location.search).get('id'); // the cow on this page shows its own result
  let before = null;

  const link = (id) => {
    const a = document.createElement('a');
    a.href = `dashboard.php?section=reviews${id ? `&id=${encodeURIComponent(id)}` : ''}`;
    a.textContent = id ? 'Review and approve' : 'Open the list';
    return a;
  };
  const show = (cows) => {
    box.hidden = !cows.length;
    if (!cows.length) return;
    const one = cows.length === 1 ? cows[0] : null;
    const title = document.createElement('strong');
    title.textContent = one ? `${one.id} is ready to approve.` : `${cows.length} cows are ready to approve.`;
    box.replaceChildren(title, ` ${one ? one.text : 'The server PC has checked them.'} `, link(one?.id));
  };
  const ask = async () => {
    if (document.hidden) return;
    const answer = await fetch('ajax/ready_cows.php').then((r) => r.json()).catch(() => null);
    if (!answer?.success) return;
    const now = JSON.stringify([answer.ready, answer.checking]);
    if (now === before) return;
    // The lists come from the server, so a list on this page is loaded again when something changed.
    if (before !== null && list && !document.activeElement?.matches('input, textarea, select')) return location.reload();
    before = now;
    if (!list) show(answer.ready.filter((c) => c.id !== open));
  };
  ask();
  setInterval(ask, 10000);
  document.addEventListener('visibilitychange', ask);
})();
