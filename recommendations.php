<?php
  require_once('cms-load.php');
  $pageTitle = "Recommendations — PUP Maragondon Campus";
  include('header.php');

  $programs = [
    [
      'id'   => 'rec-bsee',
      'num'  => '01',
      'code' => 'BSEE',
      'name' => 'Bachelor of Science in Electrical Engineering',
      'key'  => 'bsee-compliance',
    ],
    [
      'id'   => 'rec-bsme',
      'num'  => '02',
      'code' => 'BSME',
      'name' => 'Bachelor of Science in Mechanical Engineering',
      'key'  => 'bsme-compliance',
    ],
    [
      'id'   => 'rec-bsece',
      'num'  => '03',
      'code' => 'BSECE',
      'name' => 'Bachelor of Science in Electronics &amp; Communications Engineering',
      'key'  => 'bsece-compliance',
    ],
    [
      'id'   => 'rec-bseden',
      'num'  => '04',
      'code' => 'BSEDEN',
      'name' => 'Bachelor of Science in Electronics Engineering',
      'key'  => 'bseden-compliance',
    ],
    [
      'id'   => 'rec-bsba-hrm',
      'num'  => '05',
      'code' => 'BSBA-HRM',
      'name' => 'BS in Business Administration — Human Resource Management',
      'key'  => 'bsba-hrm-compliance',
    ],
  ];

  // Load recommendation data from each compliance JSON
  foreach ($programs as &$prog) {
    $d = cms_load($prog['key']);
    $prog['rec'] = $d['recommendation'] ?? [];
  }
  unset($prog);
?>

    <!-- HERO -->
    <section class="crl-hero">
      <div class="ph-bg-grid" aria-hidden="true"></div>
      <div class="crl-hero-glow" aria-hidden="true"></div>
      <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
      </div>
      <div class="ph-content reveal">
        <span class="ph-eyebrow"><i class="fa-solid fa-star"></i> AACCUP Accreditation Survey</span>
        <h1 class="ph-title">
          <span class="ph-title-thin">Accreditation</span>
          <span class="ph-title-bold">Recommendations</span>
        </h1>
        <div class="ph-gold-bar"></div>
        <div class="ph-breadcrumbs">
          <a href="index.php">Home</a>
          <span class="sep">›</span>
          <span class="current">Recommendations</span>
        </div>
      </div>
    </section>

    <!-- INTRO + CARDS -->
    <section class="crl-section">
      <div class="crl-intro reveal">
        <span class="section-eyebrow">Official Documentation</span>
        <h2>Program Recommendations</h2>
        <div class="header-underline"></div>
        <p>Select a program to view the official AACCUP accreditation recommendation document issued by the survey team.</p>
      </div>

      <div class="crl-grid stagger-parent">
        <?php foreach ($programs as $prog):
          $rec     = $prog['rec'];
          $pdf     = $rec['pdf'] ?? '';
          $label   = $rec['pdf_label'] ?? ($prog['code'] . ' Recommendation');
          $desc    = $rec['description'] ?? 'Official recommendation documents from the AACCUP accreditation survey team.';
          $hasFile = !empty(trim($pdf));
        ?>
        <div id="<?= e($prog['id']) ?>" class="crl-card reveal<?= $hasFile ? '' : ' crl-card--disabled' ?>"
          <?php if ($hasFile): ?>
            role="button" tabindex="0"
            onclick="openPDF('<?= e($pdf) ?>','<?= e($label) ?>')"
            onkeydown="if(event.key==='Enter'||event.key===' ')openPDF('<?= e($pdf) ?>','<?= e($label) ?>')"
          <?php endif; ?>>

          <!-- Header band -->
          <div class="crl-card-head">
            <div class="crl-head-icon">
              <i class="fa-solid <?= $hasFile ? 'fa-star' : 'fa-clock' ?>"></i>
            </div>
            <div class="crl-head-text">
              <span class="crl-code"><?= e($prog['code']) ?></span>
              <span class="crl-badge">AACCUP</span>
            </div>
          </div>

          <!-- Body -->
          <div class="crl-card-body">
            <div class="crl-num"><?= e($prog['num']) ?></div>
            <h3 class="crl-title"><?= e($prog['name']) ?></h3>
            <div class="crl-divider"></div>
            <p class="crl-desc"><?= e($desc) ?></p>
            <div class="crl-meta">
              <i class="fa-solid fa-file-lines"></i>
              <span><?= $hasFile ? 'Recommendation Document' : 'Document Coming Soon' ?></span>
            </div>
          </div>

          <!-- Footer -->
          <div class="crl-card-foot">
            <?php if ($hasFile): ?>
            <span class="crl-btn">
              View Document <i class="fa-solid fa-arrow-right crl-btn-arrow"></i>
            </span>
            <?php else: ?>
            <span class="crl-btn crl-btn--muted">
              <i class="fa-solid fa-hourglass-half"></i> Coming Soon
            </span>
            <?php endif; ?>
          </div>

        </div>
        <?php endforeach; ?>
      </div>
    </section>

<?php include('viewer-modal.php'); ?>
<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
</body>
</html>
