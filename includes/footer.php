</main>

  <footer class="site-foot container">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <span class="fw-semibold text-body">Bubbles Laundry Services</span>
      <span>A. Bonifacio cor. JP Laurel St., Poblacion II, Sto. Tomas City, Batangas</span>
      <span>(043) 726 4678 / 0960 3223 325</span>
      <span>Open daily, 7:00 AM to 7:00 PM</span>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.modal[data-label]').forEach(function(m) {
      m.addEventListener('show.bs.modal', function(ev) {
        var btn = ev.relatedTarget;
        var row = btn && btn.dataset.row ? JSON.parse(btn.dataset.row) : null;
        var f = m.querySelector('form');
        f.reset();
        m.querySelector('.modal-title').textContent = (row ? 'Edit ' : 'Add ') + m.dataset.label;
        f.elements['id'].value = row ? row.id : 0;
        if (row) {
          Object.keys(row).forEach(function(k) {
            var el = f.elements[k];
            if (k !== 'a' && k !== 'id' && k !== 'csrf' && el && row[k] !== null) el.value = row[k];
          });
        }
      });
    });

    document.querySelectorAll('[data-filter]').forEach(function(input) {
      input.addEventListener('input', function() {
        var q = input.value.toLowerCase();
        document.querySelectorAll(input.dataset.filter + ' tr').forEach(function(r) {
          r.hidden = q && r.textContent.toLowerCase().indexOf(q) === -1;
        });
      });
    });
  </script>
</body>

</html>