<?php
  require_once('cms-load.php');
  $pageTitle = "Compliance Reports — PUP Maragondon Campus";
  include('header.php');

  $reports = [
    [
      'num'  => '01',
      'code' => 'BSEE',
      'name' => 'Bachelor of Science in Electrical Engineering',
      'desc' => 'Covers all accreditation areas including vision-mission, faculty qualifications, library resources, and physical plant exhibits.',
      'url'  => 'bsee-compliance.php',
    ],
    [
      'num'  => '02',
      'code' => 'BSME',
      'name' => 'Bachelor of Science in Mechanical Engineering',
      'desc' => 'Covers all accreditation areas including curriculum, instruction, research, extension services, and laboratory documentation.',
      'url'  => 'bsme-compliance.php',
    ],
    [
      'num'  => '03',
      'code' => 'BSECE',
      'name' => 'Bachelor of Science in Electronics &amp; Communications Engineering',
      'desc' => 'Full accreditation compliance documentation including student services, financial management, and community extension.',
      'url'  => 'bsece-compliance.php',
    ],
    [
      'num'  => '04',
      'code' => 'BSEDEN',
      'name' => 'Bachelor of Science in Electronics Engineering',
      'desc' => 'Comprehensive exhibit folders covering all AACCUP accreditation areas with supporting records and official documentation.',
      'url'  => 'bseden-compliance.php',
    ],
    [
      'num'  => '05',
      'code' => 'BSBA-HRM',
      'name' => 'BS in Business Administration — Human Resource Management',
      'desc' => 'Compliance documentation covering student affairs, financial exhibits, and institutional research for AACCUP review.',
      'url'  => 'bsba-hrm-compliance.php',
    ],
  ];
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
        <span class="ph-eyebrow"><i class="fa-solid fa-file-lines"></i> AACCUP Accreditation Survey</span>
        <h1 class="ph-title">
          <span class="ph-title-thin">Compliance</span>
          <span class="ph-title-bold">Reports</span>
        </h1>
        <div class="ph-gold-bar"></div>
        <div class="ph-breadcrumbs">
          <a href="index.php">Home</a>
          <span class="sep">›</span>
          <span class="current">Compliance Report</span>
        </div>
      </div>
    </section>

    <!-- INTRO + CARDS -->
    <section class="crl-section">
      <div class="crl-intro reveal">
        <span class="section-eyebrow">Official Documentation</span>
        <h2>Program Compliance Reports</h2>
        <div class="header-underline"></div>
        <p>Select a program to access its official AACCUP accreditation compliance documentation, organized into exhibit folders by area.</p>
      </div>

      <div class="crl-grid stagger-parent">
        <?php foreach ($reports as $rep): ?>
        <a href="<?= e($rep['url']) ?>" class="crl-card reveal">

          <!-- Header band -->
          <div class="crl-card-head">
            <div class="crl-head-icon"><i class="fa-solid fa-folder-open"></i></div>
            <div class="crl-head-text">
              <span class="crl-code"><?= e($rep['code']) ?></span>
              <span class="crl-badge">AACCUP</span>
            </div>
          </div>

          <!-- Body -->
          <div class="crl-card-body">
            <div class="crl-num"><?= e($rep['num']) ?></div>
            <h3 class="crl-title"><?= e($rep['name']) ?></h3>
            <div class="crl-divider"></div>
            <p class="crl-desc"><?= e($rep['desc']) ?></p>
            <div class="crl-meta">
              <i class="fa-solid fa-layer-group"></i>
              <span>Accreditation Exhibit Folders</span>
            </div>
          </div>

          <!-- Footer -->
          <div class="crl-card-foot">
            <span class="crl-btn">
              View <i class="fa-solid fa-arrow-right crl-btn-arrow"></i>
            </span>
          </div>

        </a>
        <?php endforeach; ?>
      </div>
    </section>

<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
</body>
</html>
