<?php
  $pageTitle = "Certificate of Authenticity — PUP Maragondon Campus";
  require_once('cms-load.php');
  $d = cms_load('certificate');

  // Collect uploaded certificate files (label + PDF path).
  $files = [];
  foreach (($d['files'] ?? []) as $i => $f) {
    if (!empty($f['file'])) {
      $files[] = [
        'label' => trim($f['label'] ?? '') !== '' ? $f['label'] : 'Certificate ' . ($i + 1),
        'file'  => $f['file'],
      ];
    }
  }
  // Legacy fallback: single-PDF format from the first version of this page.
  if (!$files && !empty($d['certificate_pdf'])) {
    $files[] = ['label' => 'Certificate of Authenticity', 'file' => $d['certificate_pdf']];
  }

  $desc      = trim($d['description'] ?? '');
  $filesJson = json_encode($files, JSON_UNESCAPED_SLASHES);
  $pdfsAttr  = htmlspecialchars($filesJson, ENT_QUOTES, 'UTF-8');
  $many      = count($files) > 1;

  // Page-specific styles (kept here so style.css stays untouched)
  $extraHead = <<<'HTML'
  <style>
    .cert-slideshow { position: relative; }
    .cert-frame { position: relative; }
    .cert-corner {
      position: absolute;
      width: 26px; height: 26px;
      border: 1.5px solid rgba(255,215,0,0.5);
      z-index: 2;
      pointer-events: none;
      transition: width 0.3s, height 0.3s, border-color 0.3s;
    }
    .cert-corner.tl { top: -10px;    left: -10px;  border-right: none;  border-bottom: none; }
    .cert-corner.tr { top: -10px;    right: -10px; border-left: none;   border-bottom: none; }
    .cert-corner.bl { bottom: -10px; left: -10px;  border-right: none;  border-top: none; }
    .cert-corner.br { bottom: -10px; right: -10px; border-left: none;   border-top: none; }
    .cert-frame:hover .cert-corner { width: 34px; height: 34px; border-color: var(--gold); }
    .cert-viewport {
      overflow: hidden;
      border-radius: 10px;
      border: 1px solid rgba(255,215,0,0.14);
      box-shadow: 0 40px 100px rgba(0,0,0,0.55);
      background: rgba(255,255,255,0.03);
      transition: border-color 0.3s;
    }
    .cert-frame:hover .cert-viewport { border-color: rgba(255,215,0,0.35); }
    .cert-counter {
      position: absolute;
      top: 12px; right: 12px;
      z-index: 2;
      font-family: var(--font-ui);
      font-size: 0.6rem;
      font-weight: 700;
      letter-spacing: 0.12em;
      color: rgba(255,255,255,0.75);
      background: rgba(8,0,2,0.6);
      border: 1px solid rgba(255,215,0,0.35);
      padding: 4px 11px;
      border-radius: 50px;
      pointer-events: none;
      backdrop-filter: blur(4px);
    }
    .cert-meta-note {
      display: flex;
      align-items: center;
      gap: 9px;
      margin-top: 28px;
      padding-top: 16px;
      border-top: 1px dashed rgba(255,255,255,0.12);
      font-family: var(--font-ui);
      font-size: 0.68rem;
      font-weight: 600;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: rgba(255,255,255,0.35);
    }
    .cert-meta-note i { color: rgba(255,215,0,0.5); font-size: 0.8rem; }
    .cert-slides { display: flex; transition: transform 0.5s var(--ease-out); }
    .cert-slide {
      flex: 0 0 100%;
      min-width: 0;
      position: relative;
      cursor: pointer;
      min-height: 340px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .cert-slide canvas {
      width: 100%;
      height: auto;
      display: block;
      transition: transform 0.6s var(--ease-out);
    }
    .cert-slide:hover canvas { transform: scale(1.02); }
    .cert-slide-status {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 14px;
      position: absolute;
      inset: 0;
      color: rgba(255,255,255,0.3);
      border: 1.5px dashed rgba(255,215,0,0.25);
      border-radius: 10px;
      pointer-events: none;
    }
    .cert-slide-status i { font-size: 2.6rem; color: rgba(255,215,0,0.3); }
    .cert-slide-status span {
      font-family: var(--font-ui);
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 2px;
      text-transform: uppercase;
    }
    .cert-slide-caption {
      position: absolute;
      left: 0; right: 0; bottom: 0;
      padding: 26px 18px 12px;
      background: linear-gradient(to top, rgba(0,0,0,0.72), transparent);
      color: #fff;
      font-family: var(--font-ui);
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 1.5px;
      text-transform: uppercase;
      text-align: center;
      pointer-events: none;
    }
    .cert-arrow {
      position: absolute;
      top: 50%;
      transform: translateY(-50%);
      width: 42px; height: 42px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: rgba(8,0,2,0.65);
      border: 1.5px solid rgba(255,215,0,0.4);
      border-radius: 50%;
      color: var(--gold);
      font-size: 0.85rem;
      cursor: pointer;
      z-index: 2;
      transition: background 0.25s, border-color 0.25s;
    }
    .cert-arrow:hover { background: rgba(255,215,0,0.12); border-color: var(--gold); }
    .cert-arrow.prev { left: -14px; }
    .cert-arrow.next { right: -14px; }
    .cert-dots {
      display: flex;
      justify-content: center;
      gap: 8px;
      margin-top: 18px;
    }
    .cert-dot {
      width: 9px; height: 9px;
      border-radius: 50%;
      border: none;
      background: rgba(255,255,255,0.18);
      cursor: pointer;
      transition: background 0.25s, transform 0.25s;
    }
    .cert-dot.active { background: var(--gold); transform: scale(1.25); }
    @media (max-width: 768px) {
      .cert-arrow.prev { left: 6px; }
      .cert-arrow.next { right: 6px; }
    }
  </style>
HTML;

  include('header.php');
?>

    <!-- HERO -->
    <section class="exh2-hero">
      <div class="exh2-hero-overlay"></div>
      <i class="fa-solid fa-certificate exh2-hero-deco" aria-hidden="true"></i>
      <div class="exh2-hero-content reveal">
        <div class="cr-eyebrow-light"><span></span>AACCUP Accreditation Survey 2026<span></span></div>
        <h1>Certificate of <em>Authenticity</em></h1>
      </div>
    </section>

    <!-- CERTIFICATE SPOTLIGHT -->
    <section class="exh-cert-section">
      <div class="container">
        <div class="exh-cert-inner">

          <div class="exh-cert-text reveal">
            <div class="exh-cert-eyebrow"><i class="fa-solid fa-certificate"></i> Official Document</div>
            <h2>Certificate of <em>Authenticity</em></h2>
            <?php if ($desc !== ''): ?>
            <p><?= e($desc) ?></p>
            <?php endif; ?>
            <?php if ($files): ?>
            <button class="exh-cert-btn" onclick="openCert(certCurrent)">
              <i class="fa-solid fa-book-open"></i> View Certificate
            </button>
            <?php else: ?>
            <button class="exh-cert-btn" disabled style="opacity:0.4;cursor:default">
              <i class="fa-solid fa-hourglass-half"></i> Coming Soon
            </button>
            <?php endif; ?>
            <div class="cert-meta-note">
              <i class="fa-solid fa-shield-halved"></i>
              Official University Document<?= $many ? ' · ' . count($files) . ' Files' : '' ?>
            </div>
          </div>

          <div class="exh-cert-visual reveal">
            <?php if ($files): ?>
            <div class="cert-slideshow">
              <div class="cert-frame">
                <span class="cert-corner tl"></span><span class="cert-corner tr"></span>
                <span class="cert-corner bl"></span><span class="cert-corner br"></span>
                <?php if ($many): ?>
                <div class="cert-counter" id="cert-counter">1 / <?= count($files) ?></div>
                <?php endif; ?>
                <div class="cert-viewport">
                  <div class="cert-slides" id="cert-slides">
                    <?php foreach ($files as $i => $f): ?>
                    <div class="cert-slide" onclick="openCert(<?= $i ?>)" title="Open <?= e($f['label']) ?>">
                      <canvas></canvas>
                      <div class="cert-slide-status">
                        <i class="fa-solid fa-spinner fa-spin"></i>
                        <span>Loading preview…</span>
                      </div>
                      <?php if ($many): ?>
                      <div class="cert-slide-caption"><?= e($f['label']) ?></div>
                      <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                  </div>
                </div>
                <?php if ($many): ?>
                <button class="cert-arrow prev" onclick="certNav(-1)" aria-label="Previous certificate"><i class="fa-solid fa-chevron-left"></i></button>
                <button class="cert-arrow next" onclick="certNav(1)" aria-label="Next certificate"><i class="fa-solid fa-chevron-right"></i></button>
                <?php endif; ?>
              </div>
              <?php if ($many): ?>
              <div class="cert-dots" id="cert-dots">
                <?php foreach ($files as $i => $f): ?>
                <button class="cert-dot<?= $i === 0 ? ' active' : '' ?>" onclick="certGo(<?= $i ?>)" aria-label="Go to <?= e($f['label']) ?>"></button>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="exh-cert-img-wrap">
              <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;min-height:340px;border:1.5px dashed rgba(255,215,0,0.25);border-radius:10px;color:rgba(255,255,255,0.3)">
                <i class="fa-solid fa-certificate" style="font-size:2.6rem;color:rgba(255,215,0,0.3)"></i>
                <span style="font-family:var(--font-ui);font-size:0.7rem;font-weight:700;letter-spacing:2px;text-transform:uppercase">Certificate Coming Soon</span>
              </div>
            </div>
            <?php endif; ?>
            <div class="exh-cert-glow"></div>
          </div>

        </div>
      </div>
    </section>

<?php include('viewer-modal.php'); ?>
<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
<script>
/* ── Certificate slideshow + auto PDF previews ──────────────────────
   Renders page 1 of each uploaded PDF onto a <canvas> using PDF.js
   (loaded from CDN), so no separate preview photo is needed. */
var certFiles   = <?= $filesJson ?>;
var certCurrent = 0;

/* Open the flipbook with ALL files as sidebar tabs, switched to slide idx */
function openCert(idx) {
  if (!certFiles.length) return;
  openPDF(certFiles, 'Certificate of Authenticity');
  if (idx > 0) {
    var tabs = document.querySelectorAll('#pdf-modal-sidebar .pdf-tab-btn');
    if (tabs[idx]) tabs[idx].click();
  }
}

function certGo(idx) {
  var slides = document.getElementById('cert-slides');
  if (!slides) return;
  var n = certFiles.length;
  certCurrent = ((idx % n) + n) % n;
  slides.style.transform = 'translateX(-' + (certCurrent * 100) + '%)';
  document.querySelectorAll('#cert-dots .cert-dot').forEach(function(d, i) {
    d.classList.toggle('active', i === certCurrent);
  });
  var counter = document.getElementById('cert-counter');
  if (counter) counter.textContent = (certCurrent + 1) + ' / ' + n;
}
function certNav(dir) { certGo(certCurrent + dir); }

(function certRenderPreviews() {
  if (!certFiles.length) return;

  var CDN = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/';
  var certPdfLib = null;   /* private PDF.js reference — kept off window, see below */

  function fail(slide, label) {
    var status = slide.querySelector('.cert-slide-status');
    if (!status) return;
    status.innerHTML =
      '<i class="fa-solid fa-book-open"></i><span>' +
      (label || 'Click to View Certificate') + '</span>';
  }

  function renderAll() {
    if (!certPdfLib) {
      document.querySelectorAll('.cert-slide').forEach(function(s) { fail(s); });
      return;
    }
    certPdfLib.GlobalWorkerOptions.workerSrc = CDN + 'pdf.worker.min.js';

    document.querySelectorAll('.cert-slide').forEach(function(slide, i) {
      var canvas = slide.querySelector('canvas');
      certPdfLib.getDocument(certFiles[i].file).promise
        .then(function(doc) { return doc.getPage(1); })
        .then(function(page) {
          var base  = page.getViewport({ scale: 1 });
          var scale = 1100 / base.width;               /* sharp on retina */
          var vp    = page.getViewport({ scale: scale });
          canvas.width  = vp.width;
          canvas.height = vp.height;
          return page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
        })
        .then(function() {
          var status = slide.querySelector('.cert-slide-status');
          if (status) status.remove();
          slide.style.minHeight = '0';
        })
        .catch(function() { fail(slide); });
    });
  }

  var s = document.createElement('script');
  s.src = CDN + 'pdf.min.js';
  s.onload = function() {
    /* IMPORTANT: keep PDF.js OFF the global scope. The DearFlip flipbook
       (prefetched by main.js) loads its own bundled pdf.js only when
       window.pdfjsLib is absent — if it finds this incompatible version
       it hangs at "Loading WebGL 3D…". Capture privately, then remove. */
    certPdfLib = window.pdfjsLib || null;
    try { delete window.pdfjsLib; } catch (e) { window.pdfjsLib = undefined; }
    renderAll();
  };
  s.onerror = renderAll;   /* falls back to the click-to-view state */
  document.head.appendChild(s);
})();
</script>
</body>
</html>
