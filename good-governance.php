<?php
  $pageTitle = "Good Governance | PUP Maragondon Campus";
  require_once('cms-load.php');
  $d    = cms_load('good-governance');
  $hero = $d['hero']       ?? [];
  $intro= $d['intro']      ?? [];
  $cats = $d['categories'] ?? [];
  include('header.php');
?>

    <!-- PAGE HERO -->
    <div class="page-hero gg-hero">
      <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
      </div>
      <div class="page-hero-content">
        <span class="page-hero-eyebrow"><?= e($hero['eyebrow'] ?? 'Transparency & Accountability') ?></span>
        <h1><?= e($hero['title'] ?? 'Good Governance') ?></h1>
        <div class="page-hero-divider"></div>
        <p class="gg-hero-subtitle"><?= e($hero['subtitle'] ?? '') ?></p>
      </div>
      <div class="breadcrumb">
        <a href="index.php">Home</a>
        <span class="sep">›</span>
        <span class="current">Good Governance</span>
      </div>
    </div>

    <!-- INTRO / PURPOSE BANNER -->
    <section class="gg-intro-section">
      <div class="container">
        <div class="gg-intro-inner reveal">
          <div class="gg-intro-icon-col">
            <div class="gg-intro-icon-ring">
              <img src="assets/images/transparency seal.png" alt="Transparency Seal">
            </div>
          </div>
          <div class="gg-intro-text">
            <div class="gg-year-badge">FY <?= e($intro['year'] ?? '2026') ?></div>
            <h2><?= e($intro['heading'] ?? 'Transparency in Public Service') ?></h2>
            <p><?= e($intro['description'] ?? '') ?></p>
            <div class="gg-law-chips">
              <span class="gg-law-chip"><i class="fa-solid fa-gavel"></i> RA 11032</span>
              <span class="gg-law-chip"><i class="fa-solid fa-eye"></i> EO No. 2 — FOI</span>
              <span class="gg-law-chip"><i class="fa-solid fa-shield-halved"></i> Anti-Red Tape</span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- TRANSPARENCY CATEGORIES -->
    <section class="gg-categories-section">
      <div class="container">

        <div class="gg-section-header reveal">
          <span class="section-eyebrow dark">Official Documents</span>
          <h2>Transparency Documents</h2>
          <div class="header-underline"></div>
          <p class="gg-section-sub">Select a fiscal year, then click any category to view its links.</p>
        </div>

        <!-- YEAR TABS -->
        <div class="gg-year-tabs reveal">
          <?php foreach (['2023','2024','2025','2026'] as $yr): ?>
          <button class="gg-year-tab <?= $yr === '2026' ? 'active' : '' ?>"
                  data-year="<?= $yr ?>"
                  onclick="switchYear('<?= $yr ?>')">
            <i class="fa-solid fa-calendar-days"></i> <?= $yr ?>
          </button>
          <?php endforeach; ?>
        </div>

        <div class="gg-cat-list stagger-parent">
          <?php foreach ($cats as $ci => $cat):
            // Group links by year
            $byYear = [];
            foreach (['2023','2024','2025','2026'] as $yr) $byYear[$yr] = [];
            foreach ($cat['documents'] ?? [] as $doc) {
              $yr = $doc['year'] ?? '2026';
              if (isset($byYear[$yr])) $byYear[$yr][] = $doc;
            }
            $countsByYear = array_map('count', $byYear);
          ?>
          <div class="gg-cat-card stagger-child" id="gg-<?= e($cat['id'] ?? "cat-$ci") ?>">
            <button class="gg-cat-header" onclick="toggleGgCat(this)" aria-expanded="false">
              <div class="gg-cat-icon">
                <i class="fa-solid <?= e($cat['icon'] ?? 'fa-file') ?>"></i>
              </div>
              <div class="gg-cat-title-wrap">
                <span class="gg-cat-title"><?= e($cat['title'] ?? '') ?></span>
                <span class="gg-cat-desc"><?= e($cat['description'] ?? '') ?></span>
              </div>
              <div class="gg-cat-meta">
                <span class="gg-link-count"
                      data-counts='<?= htmlspecialchars(json_encode($countsByYear), ENT_QUOTES) ?>'>
                </span>
                <i class="fa-solid fa-chevron-down gg-chevron"></i>
              </div>
            </button>

            <div class="gg-cat-body" hidden>
              <?php foreach (['2023','2024','2025','2026'] as $yr): ?>
              <div class="gg-year-panel" data-year="<?= $yr ?>" <?= $yr !== '2026' ? 'hidden' : '' ?>>
                <?php if (!empty($byYear[$yr])): ?>
                <ul class="gg-doc-list">
                  <?php foreach ($byYear[$yr] as $doc): ?>
                  <li class="gg-doc-item">
                    <div class="gg-doc-icon-wrap gg-link-icon">
                      <i class="fa-solid fa-link"></i>
                    </div>
                    <div class="gg-doc-info">
                      <span class="gg-doc-title"><?= e($doc['title'] ?? 'Link') ?></span>
                    </div>
                    <?php if (!empty($doc['url'])): ?>
                    <a class="gg-link-btn"
                       href="<?= e($doc['url']) ?>"
                       target="_blank" rel="noopener noreferrer">
                      <i class="fa-solid fa-arrow-up-right-from-square"></i> Open
                    </a>
                    <?php else: ?>
                    <span class="gg-doc-pending">
                      <i class="fa-solid fa-clock"></i> Coming Soon
                    </span>
                    <?php endif; ?>
                  </li>
                  <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <div class="gg-empty">
                  <i class="fa-solid fa-link-slash"></i>
                  <p>No links available for <?= $yr ?> yet.</p>
                </div>
                <?php endif; ?>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

      </div>
    </section>

<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
<script>
let currentYear = '2026';

function switchYear(year) {
  currentYear = year;

  document.querySelectorAll('.gg-year-tab').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.year === year);
  });

  document.querySelectorAll('.gg-year-panel').forEach(panel => {
    panel.hidden = panel.dataset.year !== year;
  });

  updateLinkCounts();
}

function updateLinkCounts() {
  document.querySelectorAll('.gg-link-count').forEach(el => {
    const counts = JSON.parse(el.dataset.counts || '{}');
    const n = counts[currentYear] || 0;
    el.textContent = n + (n === 1 ? ' link' : ' links');
  });
}

function toggleGgCat(btn) {
  const body    = btn.nextElementSibling;
  const chevron = btn.querySelector('.gg-chevron');
  const isOpen  = !body.hidden;

  body.hidden = isOpen;
  btn.setAttribute('aria-expanded', String(!isOpen));
  chevron.style.transform = isOpen ? '' : 'rotate(180deg)';

  if (!isOpen) {
    body.querySelectorAll('.gg-year-panel').forEach(p => {
      p.hidden = p.dataset.year !== currentYear;
    });
  }
}

updateLinkCounts();
</script>
</body>
</html>
