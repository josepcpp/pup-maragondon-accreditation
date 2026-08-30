<?php
  $pageTitle = "Exhibit — PUP Maragondon Campus";
  require_once('cms-load.php');
  $d   = cms_load('exhibit');
  include('header.php');
?>

    <!-- HERO -->
    <section class="exh2-hero">
      <div class="exh2-hero-overlay"></div>
      <i class="fa-solid fa-layer-group exh2-hero-deco" aria-hidden="true"></i>
      <div class="exh2-hero-content reveal">
        <div class="cr-eyebrow-light"><span></span>AACCUP Accreditation Survey 2026<span></span></div>
        <h1>University <em>Exhibits</em></h1>
        <p>Official documents, certificates, and institutional exhibits compiled for the AACCUP Accreditation Survey.</p>
      </div>
    </section>

    <!-- STATS STRIP -->
    <section class="stats-strip">
      <div class="container stats-grid">
        <?php foreach ($d['stats'] ?? [] as $i => $stat): ?>
        <div class="stat-item reveal" style="<?= $i > 0 ? 'transition-delay:' . ($i * 0.1) . 's' : '' ?>">
          <span class="counter stat-number" data-target="<?= (int)($stat['target'] ?? 0) ?>">0</span>
          <?php if (!empty($stat['suffix'])): ?><span class="stat-suffix"><?= e($stat['suffix']) ?></span><?php endif; ?>
          <p class="stat-label"><?= e($stat['label'] ?? '') ?></p>
        </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- DOCUMENTS GRID -->
    <section class="exhibit-section exh2-section">
      <div class="container">
        <div class="section-intro reveal">
          <h2>Official University Documents</h2>
          <p>Click any document card to open and read the full file.</p>
        </div>
        <div class="exhibit-grid exh2-grid">
          <?php foreach ($d['cards'] ?? [] as $i => $card):
            $pdfs = [];
            if (!empty($card['pdf']))
              $pdfs[] = ['label' => $card['pdf_label'] ?? 'Document', 'file' => $card['pdf']];
            foreach ($card['pdfs'] ?? [] as $p)
              if (!empty($p['file']) || !empty($p['children'])) $pdfs[] = $p;
            $pdfsAttr  = htmlspecialchars(json_encode($pdfs), ENT_QUOTES, 'UTF-8');
            $titleAttr = htmlspecialchars($card['title'] ?? '', ENT_QUOTES, 'UTF-8');
          ?>
          <div class="exhibit-card exh2-card reveal" style="--delay:<?= round(0.05 + $i * 0.05, 2) ?>s"
               id="<?= e($card['id'] ?? '') ?>"
               <?php if (!empty($pdfs)): ?>
               data-pdfs='<?= $pdfsAttr ?>'
               data-title="<?= $titleAttr ?>"
               onclick="openPDF(JSON.parse(this.dataset.pdfs), this.dataset.title)"
               <?php endif; ?>>
            <div class="exh2-body">
              <div class="exh2-card-hd">
                <div class="exh2-head-icon"><i class="fa-solid fa-file-lines"></i></div>
                <div class="exh2-head-text">
                  <span class="exh2-doc-num"><?= e($card['badge'] ?? '') ?></span>
                  <span class="exh2-aaccup-tag">EXHIBIT</span>
                </div>
              </div>
              <div class="exh2-card-bd">
                <span class="exh2-num-bg"><?= e($card['badge'] ?? '') ?></span>
                <h3 class="exh2-title"><?= e($card['title'] ?? '') ?></h3>
                <div class="exh2-divider"></div>
                <p class="exh2-desc"><?= e($card['description'] ?? '') ?></p>
                <div class="exh2-meta">
                  <i class="fa-solid fa-layer-group"></i>
                  <span>Official University Exhibit</span>
                </div>
              </div>
              <div class="exh2-card-foot">
                <?php if (!empty($pdfs)): ?>
                <button class="exh2-btn"
                  data-pdfs='<?= $pdfsAttr ?>'
                  data-title="<?= $titleAttr ?>"
                  onclick="event.stopPropagation();openPDF(JSON.parse(this.dataset.pdfs),this.dataset.title)">
                  View <i class="fa-solid fa-arrow-right exh2-btn-arrow"></i>
                </button>
                <?php else: ?>
                <button class="exh2-btn" disabled style="opacity:0.4;cursor:default">
                  Coming Soon <i class="fa-solid fa-hourglass-half exh2-btn-arrow"></i>
                </button>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

<?php include('viewer-modal.php'); ?>
<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
</body>
</html>
