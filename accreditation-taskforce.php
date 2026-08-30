<?php
  $pageTitle = "Accreditation Taskforce | PUP Maragondon Campus";
  require_once('cms-load.php');
  $d          = cms_load('accreditation-taskforce');
  $hero       = $d['hero']       ?? [];
  $survey     = $d['survey']     ?? [];
  $committees = $d['committees'] ?? [];
  include('header.php');
?>

    <!-- PAGE HERO -->
    <div class="page-hero atf-hero">
      <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
      </div>
      <div class="page-hero-content">
        <span class="page-hero-eyebrow"><?= e($hero['eyebrow'] ?? 'AACCUP Accreditation Survey 2026') ?></span>
        <h1><?= e($hero['title'] ?? 'Accreditation Taskforce') ?></h1>
        <div class="page-hero-divider"></div>
        <p class="gg-hero-subtitle"><?= e($hero['subtitle'] ?? '') ?></p>
      </div>
      <div class="breadcrumb">
        <a href="index.php">Home</a>
        <span class="sep">›</span>
        <span class="current">Accreditation Taskforce</span>
      </div>
    </div>

    <!-- SURVEY DESCRIPTION -->
    <?php if (!empty($survey['description'])): ?>
    <section class="atf-desc-section">
      <div class="container">
        <div class="atf-desc-inner reveal">
          <div class="atf-desc-icon-wrap">
            <i class="fa-solid fa-award"></i>
          </div>
          <p><?= e($survey['description']) ?></p>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <!-- COMMITTEES -->
    <section class="atf-committees-section">
      <div class="container">

        <div class="atf-section-header reveal">
          <span class="section-eyebrow">Meet the Team</span>
          <h2>Taskforce Committees</h2>
          <div class="header-underline"></div>
        </div>

        <?php foreach ($committees as $ci => $committee):
          $memberCount = count($committee['members'] ?? []);
        ?>
        <div class="atf-committee reveal" style="transition-delay: <?= min($ci * 0.06, 0.42) ?>s">

          <!-- Committee Header -->
          <div class="atf-committee-hd">
            <div class="atf-committee-icon">
              <i class="fa-solid <?= e($committee['icon'] ?? 'fa-users') ?>"></i>
            </div>
            <div class="atf-committee-meta">
              <h3><?= e($committee['title'] ?? '') ?></h3>
              <?php if (!empty($committee['description'])): ?>
              <p><?= e($committee['description']) ?></p>
              <?php endif; ?>
            </div>
            <div class="atf-count-badge">
              <strong><?= $memberCount ?></strong>
              <span><?= $memberCount !== 1 ? 'members' : 'member' ?></span>
            </div>
          </div>

          <!-- Members -->
          <?php if (!empty($committee['members'])): ?>
          <div class="atf-members-grid">
            <?php foreach ($committee['members'] as $member): ?>
            <div class="atf-member-card">
              <div class="atf-avatar">
                <?php if (!empty($member['image'])): ?>
                  <img src="<?= e($member['image']) ?>"
                       alt="<?= e($member['image_alt'] ?? $member['name'] ?? '') ?>"
                       onerror="this.parentElement.innerHTML='<i class=\'fa-solid fa-user-tie\'></i>'" />
                <?php else: ?>
                  <i class="fa-solid fa-user-tie"></i>
                <?php endif; ?>
              </div>
              <div class="atf-member-info">
                <h4><?= e($member['name'] ?? '') ?></h4>
                <?php if (!empty($member['position'])): ?>
                <span class="atf-member-pos"><?= e($member['position']) ?></span>
                <?php endif; ?>
                <?php if (!empty($member['dept'])): ?>
                <span class="atf-member-dept"><?= e($member['dept']) ?></span>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php else: ?>
          <div class="atf-members-empty">
            <i class="fa-solid fa-user-plus"></i>
            <p>Members will be assigned soon.</p>
          </div>
          <?php endif; ?>

        </div>
        <?php endforeach; ?>

      </div>
    </section>

<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
</body>
</html>
