<?php
  require_once('cms-load.php');
  $pageTitle = "Programs Under Survey — PUP Maragondon Campus";

  $programs = [
    [
      'key'  => 'bsee-program',
      'num'  => '01',
      'code' => 'BSEE',
      'name' => 'Bachelor of Science in Electrical Engineering',
      'desc' => 'Develops globally competent electrical engineers with expertise in power systems, electronics, and industrial automation.',
      'url'  => 'bsee-program.php',
    ],
    [
      'key'  => 'bsme-program',
      'num'  => '02',
      'code' => 'BSME',
      'name' => 'Bachelor of Science in Mechanical Engineering',
      'desc' => 'Produces skilled mechanical engineers proficient in thermodynamics, machine design, and advanced manufacturing.',
      'url'  => 'bsme-program.php',
    ],
    [
      'key'  => 'bsece-program',
      'num'  => '03',
      'code' => 'BSECE',
      'name' => 'Bachelor of Science in Electronics &amp; Communications Engineering',
      'desc' => 'Trains engineers in electronics, telecommunications, signal processing, and modern communication systems.',
      'url'  => 'bsece-program.php',
    ],
    [
      'key'  => 'bseden-program',
      'num'  => '04',
      'code' => 'BSEDEN',
      'name' => 'Bachelor of Science in Electronics Engineering',
      'desc' => 'Prepares graduates to design and maintain electronic systems across industrial and consumer applications.',
      'url'  => 'bseden-program.php',
    ],
    [
      'key'  => 'bsba-hrm-program',
      'num'  => '05',
      'code' => 'BSBA-HRM',
      'name' => 'BS in Business Administration — Human Resource Management',
      'desc' => 'Develops business professionals with expertise in people management, HR strategy, and organizational development.',
      'url'  => 'bsba-hrm-program.php',
    ],
  ];

  foreach ($programs as &$prog) {
    $d = cms_load($prog['key']);
    $prog['image'] = $d['gallery'][0]['image'] ?? '';
  }
  unset($prog);

  include('header.php');
?>

    <!-- PROGRAMS HERO -->
    <section class="programs-hero">
      <div class="ph-bg-grid" aria-hidden="true"></div>
      <div class="ph-glow" aria-hidden="true"></div>
      <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
      </div>
      <div class="ph-content reveal">
        <span class="ph-eyebrow"><i class="fa-solid fa-graduation-cap"></i> PUP Maragondon Campus</span>
        <h1 class="ph-title">
          <span class="ph-title-thin">Programs</span>
          <span class="ph-title-bold">Under Survey</span>
        </h1>
        <div class="ph-gold-bar"></div>
        <p class="ph-subtitle">Five academic programs undergoing AACCUP accreditation — shaping engineers and business leaders for a demanding world.</p>
        <div class="ph-breadcrumbs">
          <a href="index.php">Home</a>
          <span class="sep">›</span>
          <span class="current">Programs Under Survey</span>
        </div>
      </div>
      <div class="ph-scroll-hint" aria-hidden="true">
        <span>Explore Programs</span>
        <i class="fa-solid fa-chevron-down"></i>
      </div>
    </section>

    <!-- PROGRAM CARDS -->
    <section class="programs-grid-section">
      <div class="prog-cards-grid stagger-parent">
        <?php foreach ($programs as $prog): ?>
        <a href="<?= e($prog['url']) ?>" class="prog-card reveal">
          <img class="prog-card-img"
               src="<?= e($prog['image']) ?>"
               alt="<?= e($prog['code']) ?>"
               onerror="this.style.opacity=0" />
          <div class="prog-card-overlay"></div>
          <div class="prog-card-watermark"><?= e($prog['code']) ?></div>
          <div class="prog-card-content">
            <span class="prog-card-num"><?= e($prog['num']) ?></span>
            <span class="prog-card-code"><?= e($prog['code']) ?></span>
            <h3 class="prog-card-name"><?= e($prog['name']) ?></h3>
            <p class="prog-card-desc"><?= e($prog['desc']) ?></p>
            <span class="prog-card-btn">Access Program <i class="fa-solid fa-arrow-right"></i></span>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </section>

<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
</body>
</html>
