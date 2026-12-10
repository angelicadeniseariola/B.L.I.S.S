document.querySelectorAll('.modal').forEach(m => m.addEventListener('show.bs.modal', ev => {
  const form = m.querySelector('form'); form.reset();
  const row = ev.relatedTarget && ev.relatedTarget.dataset.row;
  const d = row ? JSON.parse(row) : {};
  for (const el of form.elements) if (el.name && el.name !== 'a' && el.name in d) el.value = d[el.name];
  m.querySelector('.modal-title').textContent = (d.id ? 'Edit ' : 'Add ') + m.dataset.label;
}));
