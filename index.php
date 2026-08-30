<?php
  $pageTitle = "PUP Maragondon Campus";
  require_once('cms-load.php');
  $d = cms_load('index');

  $programs_list = [
    ['key'=>'bsee-program',    'num'=>'01', 'code'=>'BSEE',     'name'=>'Bachelor of Science in Electrical Engineering',               'desc'=>'Develops globally competent electrical engineers with expertise in power systems, electronics, and industrial automation.',              'url'=>'bsee-program.php'],
    ['key'=>'bsme-program',    'num'=>'02', 'code'=>'BSME',     'name'=>'Bachelor of Science in Mechanical Engineering',              'desc'=>'Produces skilled mechanical engineers proficient in thermodynamics, machine design, and advanced manufacturing.',                     'url'=>'bsme-program.php'],
    ['key'=>'bsece-program',   'num'=>'03', 'code'=>'BSECE',    'name'=>'Bachelor of Science in Electronics Engineering',             'desc'=>'Trains engineers in electronics, telecommunications, signal processing, and modern communication systems.',                         'url'=>'bsece-program.php'],
    ['key'=>'bseden-program',  'num'=>'04', 'code'=>'BSEDEN',   'name'=>'Bachelor of Secondary Education Major in English',           'desc'=>'Shapes compassionate and innovative English language educators for Philippine secondary schools.',                                   'url'=>'bseden-program.php'],
    ['key'=>'bsba-hrm-program','num'=>'05', 'code'=>'BSBA-HRM', 'name'=>'BS Business Administration — Human Resource Management',    'desc'=>'Develops business professionals with expertise in people management, HR strategy, and organizational development.',                    'url'=>'bsba-hrm-program.php'],
  ];
  foreach ($programs_list as &$pl) {
    $pd = cms_load($pl['key']);
    $pl['image'] = $pd['gallery'][0]['image'] ?? '';
  }
  unset($pl);
  
    // AACCUP accreditation showcase button (hero) — appears once a PDF
  // is uploaded in the CMS; until then the "Scroll to Learn More"
  // link is shown instead.
  $aaccupPdf   = $d['hero']['aaccup_pdf'] ?? '';
  $aaccupLabel = trim($d['hero']['aaccup_label'] ?? '') !== ''
    ? $d['hero']['aaccup_label']
    : 'View AACCUP Level 2 Accreditation 2022';

  $extraHead = <<<'HTML'
  <style>
    .btn-aaccup {
      font-family: var(--font-ui);
      position: relative;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 15px 32px;
      background: rgba(255,215,0,0.08);
      color: var(--gold);
      border: 1.5px solid rgba(255,215,0,0.55);
      border-radius: 50px;
      font-size: 0.85rem;
      font-weight: 700;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      cursor: pointer;
      overflow: hidden;
      backdrop-filter: blur(6px);
      transition: background 0.35s, border-color 0.35s, box-shadow 0.35s, transform 0.3s var(--ease-out);
      animation: aaccupGlow 3.2s ease-in-out infinite;
    }
    .btn-aaccup i { font-size: 1rem; }
    .btn-aaccup::before {
      content: "";
      position: absolute;
      top: 0; left: -80%;
      width: 55%; height: 100%;
      background: linear-gradient(105deg, transparent, rgba(255,255,255,0.28), transparent);
      transform: skewX(-20deg);
      transition: left 0.6s var(--ease-out);
      pointer-events: none;
    }
    .btn-aaccup:hover {
      animation: none;
      background: rgba(255,215,0,0.16);
      border-color: var(--gold);
      box-shadow: 0 8px 28px rgba(255,215,0,0.3);
      transform: translateY(-2px);
    }
    .btn-aaccup:hover::before { left: 125%; }
    @keyframes aaccupGlow {
      0%, 100% { box-shadow: 0 4px 18px rgba(255,215,0,0.12); }
      50%      { box-shadow: 0 4px 28px rgba(255,215,0,0.32); }
    }
    @media (max-width: 768px) {
      .btn-aaccup { padding: 13px 22px; font-size: 0.74rem; }
    }
  </style>
HTML;


  include('header.php');
?>

    <!-- HERO SECTION -->
    <div class="hero-section" id="home">
      <div class="particles-container" aria-hidden="true">
        <span class="particle"></span><span class="particle"></span>
        <span class="particle"></span><span class="particle"></span>
        <span class="particle"></span><span class="particle"></span>
        <span class="particle"></span><span class="particle"></span>
      </div>
      <main class="hero-content">
        <div class="hero-badge"><?= e($d['hero']['badge'] ?? 'Accreditation Survey 2026') ?></div>
        <h1><?= e($d['hero']['title'] ?? 'PUP Maragondon Campus') ?></h1>
        <p class="hero-subtitle"><?= e($d['hero']['subtitle'] ?? '') ?></p>
        <div class="hero-cta-group">
          <a href="https://pupmcinteractivemap.vercel.app/index.html" class="btn-explore">PUPMC Interactive Map</a>
            <?php if (!empty($aaccupPdf)): ?>
          <button class="btn-aaccup"
            data-pdf="<?= e($aaccupPdf) ?>" data-label="<?= e($aaccupLabel) ?>"
            onclick="openPDF(this.dataset.pdf, this.dataset.label)">
            <i class="fa-solid fa-award"></i> <?= e($aaccupLabel) ?>
          </button>
          <?php else: ?>
          <a href="#about" class="btn-ghost">Scroll to Learn More <i class="fa-solid fa-arrow-down"></i></a>
          <?php endif; ?>

        </div>
      </main>
      <div class="hero-scroll-indicator" aria-hidden="true">
        <div class="scroll-line"></div>
        <span>SCROLL</span>
      </div>
    </div>

    <!-- STATS STRIP -->
    <section class="stats-strip">
      <div class="container stats-grid">
        <?php foreach ($d['stats'] ?? [] as $i => $stat): ?>
        <div class="stat-item reveal" style="<?= $i > 0 ? 'transition-delay:' . ($i * 0.1) . 's' : '' ?>">
          <span class="counter stat-number" data-target="<?= (int)($stat['target'] ?? 0) ?>"<?= !empty($stat['id']) && $stat['id'] === 'founded' ? ' data-raw="1"' : '' ?>>0</span>

          <?php if (!empty($stat['suffix'])): ?><span class="stat-suffix"><?= e($stat['suffix']) ?></span><?php endif; ?>
          <p class="stat-label"><?= e($stat['label'] ?? '') ?></p>
        </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- MESSAGE FROM THE DIRECTOR -->
    <section class="director-section" id="about">
      <div class="container director-container">
        <div class="director-image-wrapper reveal-left">
          <div class="director-img-frame">
            <img src="<?= e($d['director']['image'] ?? '') ?>"
                 alt="<?= e($d['director']['image_alt'] ?? 'Branch Director') ?>"
                 class="director-img"
                 style="object-position:<?= e($d['director']['image_position'] ?? '50% 20%') ?>" />
          </div>
          <div class="director-accent-block" aria-hidden="true"></div>
          <?php $dirVid = yt_id($d['director']['video_url'] ?? ''); if ($dirVid): ?>
          <button class="director-watch-btn" onclick="openNarrVideo('<?= e($dirVid) ?>', 'Message from the Director')">
            <i class="fa-solid fa-play"></i> Watch Message
          </button>
          <?php endif; ?>
        </div>
        <div class="director-text-content reveal-right">
          <div class="director-header">
            <span class="section-eyebrow">A Word From Leadership</span>
            <h2>MESSAGE FROM THE DIRECTOR</h2>
            <div class="header-underline"></div>
          </div>
          <div class="director-body">
            <?php foreach ($d['director']['paragraphs'] ?? [] as $para): ?>
              <p><?= e($para) ?></p>
            <?php endforeach; ?>
          </div>
          <div class="director-signature">
            <div class="signature-line"></div>
            <span class="director-name"><?= e($d['director']['name'] ?? '') ?></span>
            <span class="director-title"><?= e($d['director']['title'] ?? '') ?></span>
          </div>
        </div>
      </div>
    </section>

    <!-- PROGRAMS UNDER SURVEY -->
    <section class="programs-grid-section" id="programs">
      <div class="idx-programs-hd reveal">
        <span class="section-eyebrow light">Academic Excellence</span>
        <h2>PROGRAMS UNDER SURVEY</h2>
        <div class="idx-programs-bar"></div>
      </div>
      <div class="prog-cards-grid stagger-parent">
        <?php foreach ($programs_list as $prog): ?>
        <a href="<?= e($prog['url']) ?>" class="prog-card stagger-child">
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

    <!-- CAMPUS FACILITIES -->
    <section class="facilities-section" id="facilities">
      <div class="container">
        <div class="facilities-header reveal-left">
          <span class="section-eyebrow dark">Our Campus</span>
          <h2>CAMPUS FACILITIES</h2>
          <p>Take a glimpse of our learning environment and modern facilities.</p>
        </div>
        <div class="facilities-grid stagger-parent">
          <?php foreach ($d['facilities'] ?? [] as $fac): ?>
          <div class="facility-card stagger-child">
            <img src="<?= e($fac['image'] ?? '') ?>" alt="<?= e($fac['alt'] ?? '') ?>" />
            <div class="facility-overlay"><span class="facility-label"><?= e($fac['label'] ?? '') ?></span></div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="facilities-action reveal">
          <a href="https://pupmcinteractivemap.vercel.app/index.html" class="btn-outline">VIEW FULL GALLERY ON MAP</a>
        </div>
      </div>
    </section>

    <!-- AUDIO VISUAL PRESENTATIONS -->
    <section class="avp-section" id="presentations">
      <div class="container">
        <div class="avp-header reveal">
          <span class="section-eyebrow light">See It Yourself </span>
          <h2>OVERALL AUDIO VISUAL PRESENTATIONS</h2>
          <p>Discover the Polytechnic University of the Philippines Maragondon Campus through our cinematic tours.</p>
        </div>
        <div class="avp-grid stagger-parent">
          <?php foreach ($d['avp'] ?? [] as $vid): ?>
          <div class="avp-card stagger-child">
            <div class="video-wrapper">
              <?php if (!empty($vid['youtube_id'])): ?>
              <iframe
                src="https://www.youtube.com/embed/<?= e($vid['youtube_id']) ?>?si=CMS"
                title="<?= e($vid['title'] ?? '') ?>"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture;"
                allowfullscreen></iframe>
              <?php else: ?>
              <div class="video-placeholder">
                <div class="vp-play-ring">
                  <i class="fa-solid fa-play"></i>
                </div>
                <span class="vp-label">Coming Soon</span>
              </div>
              <?php endif; ?>
            </div>
            <div class="avp-info">
              <div class="avp-info-text">
                <h3><?= e($vid['title'] ?? '') ?></h3>
                <p><?= e($vid['description'] ?? '') ?></p>
              </div>
              <?php if (!empty($vid['youtube_id'])): ?>
              <button class="avp-watch-btn"
                      data-yt="<?= e($vid['youtube_id']) ?>"
                      data-title="<?= e($vid['title'] ?? '') ?>"
                      data-desc="<?= e($vid['description'] ?? '') ?>"
                      onclick="watchModal(this)">
                <i class="fa-solid fa-play"></i> Watch
              </button>
              <?php else: ?>
              <span class="avp-watch-soon"><i class="fa-solid fa-hourglass-half"></i> Soon</span>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- VIDEO MODAL -->
    <div id="avp-modal" class="avp-modal" onclick="closeAvpModal(event)">
      <div class="avp-modal-box">
        <button class="avp-modal-close" onclick="closeAvpModal()" aria-label="Close">
          <i class="fa-solid fa-xmark"></i>
        </button>
        <div class="avp-modal-video">
          <iframe id="avp-modal-iframe" src="" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
        </div>
        <div class="avp-modal-info">
          <h3 id="avp-modal-title"></h3>
          <p id="avp-modal-desc"></p>
        </div>
      </div>
    </div>

<?php include('viewer-modal.php'); ?>
<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
<script>
function watchModal(btn) {
  const ytId  = btn.dataset.yt;
  const title = btn.dataset.title;
  const desc  = btn.dataset.desc;

  document.getElementById('avp-modal-iframe').src =
    'https://www.youtube.com/embed/' + ytId + '?autoplay=1&rel=0';
  document.getElementById('avp-modal-title').textContent = title;
  document.getElementById('avp-modal-desc').textContent  = desc;

  document.getElementById('avp-modal').classList.add('show');
  document.body.style.overflow = 'hidden';
}

function closeAvpModal(e) {
  if (e && e.target !== document.getElementById('avp-modal')) return;
  document.getElementById('avp-modal').classList.remove('show');
  document.getElementById('avp-modal-iframe').src = '';
  document.body.style.overflow = '';
}

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    document.getElementById('avp-modal').classList.remove('show');
    document.getElementById('avp-modal-iframe').src = '';
    document.body.style.overflow = '';
  }
});
</script>
</body>
</html>
