</div>

<!-- Modal confirm padrÃ£o (reutiliza .nexus-modal do seu CSS) -->
<div class="nexus-modal" id="confirm-modal">
  <div class="nexus-modal-content small">
    <div class="nexus-modal-header">
      <div class="nexus-modal-title">Confirmar</div>
      <button class="modal-close" data-close="confirm-modal">Ã—</button>
    </div>
    <p id="confirm-text" style="color:#cbd5e1;"></p>
    <div class="modal-footer">
      <button class="nexus-btn" data-close="confirm-modal">Cancelar</button>
      <button class="nexus-btn danger" id="confirm-ok">OK</button>
    </div>
  </div>
</div>

<script>
(function () {
  const modal = document.getElementById('confirm-modal');
  const txt = document.getElementById('confirm-text');
  const ok = document.getElementById('confirm-ok');
  let cb = null;

  function close() { modal.style.display = 'none'; cb = null; }
  document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-close]');
    if (c) close();
  });

  window.nexusConfirm = function (message, onOk) {
    txt.textContent = message || 'Confirmar aÃ§Ã£o?';
    cb = onOk || null;
    modal.style.display = 'flex';
  };

  ok.addEventListener('click', () => {
    if (cb) cb();
    close();
  });
})();
</script>

</body>
</html>



