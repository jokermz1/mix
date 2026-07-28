<?php
declare(strict_types=1);

/**
 * Customer layout footer
 *
 * Variáveis opcionais:
 * - $extraScripts (string) HTML com scripts extra (inline ou <script src=...>)
 */
$extraScripts = (string)($extraScripts ?? '');
?>
    </main>
  </div>

  <script>
    (function(){
      const sidebar = document.getElementById('sidebar');
      const btnA = document.getElementById('btnSidebar');
      const btnB = document.getElementById('btnSidebarTop');

      function toggle(){
        if (!sidebar) return;
        const open = sidebar.classList.toggle('open');
        document.body.classList.toggle('has-dim', open);
      }
      btnA && btnA.addEventListener('click', toggle);
      btnB && btnB.addEventListener('click', toggle);

      // fecha no clique fora (mobile)
      document.addEventListener('click', function(e){
        if (!sidebar) return;
        if (window.matchMedia('(max-width: 980px)').matches) {
          const isOpen = sidebar.classList.contains('open');
          if (!isOpen) return;
          const t = e.target;
          const clickedInside = sidebar.contains(t) || (btnA && btnA.contains(t)) || (btnB && btnB.contains(t));
          if (!clickedInside) toggle();
        }
      });

      // toast helper
      window.__toast = function(msg){
        const el = document.getElementById('toast');
        if (!el) return;
        el.textContent = msg;
        el.classList.add('show');
        clearTimeout(window.__toastTimer);
        window.__toastTimer = setTimeout(()=>el.classList.remove('show'), 2400);
      }
    })();
  </script>

  <?= $extraScripts ?>
</body>
</html>
