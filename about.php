<?php
  $pageTitle = "About | PUP Maragondon Campus";
  require_once('cms-load.php');
  $d    = cms_load('about');
  $hist = $d['history']     ?? [];
  $vmv  = $d['vmv']         ?? [];
  include('header.php');
?>

    <!-- PAGE HERO BANNER -->
    <div class="page-hero">
      <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
      </div>
      <div class="page-hero-content">
        <span class="page-hero-eyebrow">Who We Are</span>
        <h1>About <span>PUPMC</span></h1>
        <div class="page-hero-divider"></div>
      </div>
      <div class="breadcrumb">
        <a href="index.php">Home</a>
        <span class="sep">›</span>
        <span class="current">About</span>
      </div>
    </div>

    <!-- HISTORY SECTION -->
    <section class="history-section">
      <div class="container">
        <div class="history-layout">
          <div class="history-img-stack reveal-left">
            <img src="<?= e($hist['image_main'] ?? '') ?>"
                 alt="<?= e($hist['image_main_alt'] ?? 'PUP Maragondon Campus') ?>"
                 class="history-img-main" />
            <img src="<?= e($hist['image_accent'] ?? '') ?>"
                 alt="<?= e($hist['image_accent_alt'] ?? '') ?>"
                 class="history-img-accent" />
            <div class="history-badge"><span><?= e($hist['badge_years'] ?? '120+') ?></span> Years of<br />Excellence</div>
          </div>
          <div class="history-text reveal-right">
            <span class="section-eyebrow dark">Our Story</span>
            <h2>History &amp;<br />Background</h2>
            <div class="header-underline"></div>
            <div class="history-body" id="hist-body">
              <?php foreach ($hist['paragraphs'] ?? [] as $para): ?>
                <p><?= e($para) ?></p>
              <?php endforeach; ?>
            </div>
            <button class="hist-read-more" id="hist-read-more" onclick="histToggle(this)" style="display:none">
              Read More <i class="fa-solid fa-chevron-down"></i>
            </button>
            
            <?php $histVid = yt_id($hist['video_url'] ?? ''); if ($histVid): ?>
                <button class="director-watch-btn" style="margin-left:auto"
                    onclick="openNarrVideo('<?= e($histVid) ?>', 'PUP-Maragondon History')">
                        <i class="fa-solid fa-play"></i> Watch PUP-Maragondon History
                </button>
            <?php endif; ?>

          </div>
        </div>
      </div>
    </section>

    <!-- VISION MISSION VALUES -->
    <section class="vmv-section">
      <div class="container">
        <div class="vmv-header reveal">
          <span class="section-eyebrow dark">Our Foundation</span>
          <h2>Vision, Mission &amp; Values</h2>
          <div class="header-underline"></div>
        </div>
        <div class="vmv-grid stagger-parent">
          <div class="vmv-card stagger-child">
            <div class="vmv-icon"><i class="fa-solid fa-eye"></i></div>
            <h3>Vision</h3>
            <p><?= e($vmv['vision'] ?? '') ?></p>
          </div>
          <div class="vmv-card stagger-child">
            <div class="vmv-icon"><i class="fa-solid fa-bullseye"></i></div>
            <h3>Mission</h3>
            <p><?= e($vmv['mission'] ?? '') ?></p>
          </div>
          <div class="vmv-card stagger-child">
            <div class="vmv-icon"><i class="fa-solid fa-star"></i></div>
            <h3>Core Values</h3>
            <ul class="vmv-values-list">
              <?php foreach ($vmv['core_values_brief'] ?? [] as $val): ?>
              <li><i class="fa-solid fa-circle"></i><span><?= e($val) ?></span></li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    </section>

    <!-- CAMPUS TIMELINE -->
    <?php if (!empty($d['timeline'])): ?>
    <section class="timeline-section">
      <div class="container">
        <!-- decorative corner arcs -->
        <div class="tl-deco-arc"></div>
        <div class="tl-deco-arc"></div>
        <div class="tl-deco-arc"></div>
        <div class="tl-deco-arc"></div>

        <div class="timeline-header reveal">
          <span class="section-eyebrow dark">Our Journey</span>
          <h2>Campus Timeline</h2>
          <div class="header-underline"></div>
        </div>

        <div class="tl-wrapper">
          <div class="tl-spine"></div>
          <?php foreach ($d['timeline'] as $i => $entry): ?>
          <div class="tl-item <?= $i % 2 === 0 ? 'tl-left' : 'tl-right' ?> reveal">

            <div class="tl-node">
              <div class="tl-dot"></div>
              <div class="tl-ring"></div>
            </div>

            <div class="tl-card">
              <div class="tl-card-inner">
                <span class="tl-year"><?= e($entry['year'] ?? '') ?></span>
                <p class="tl-short"><?= e($entry['event'] ?? '') ?></p>
                <button class="tl-toggle-btn" aria-label="Expand details">
                  <i class="fa-solid fa-plus"></i>
                </button>
              </div>

              <div class="tl-detail">
                <div class="tl-img-wrap">
                  <?php if (!empty($entry['image'])): ?>
                    <img src="<?= e($entry['image']) ?>"
                         alt="<?= e($entry['image_alt'] ?? '') ?>"
                         onerror="this.parentElement.innerHTML=this.parentElement.innerHTML.replace(/<img[^>]*>/,'<div class=\'tl-img-placeholder\'><i class=\'fa-solid fa-image\'></i></div>')" />
                  <?php else: ?>
                    <div class="tl-img-placeholder">
                      <i class="fa-solid fa-image"></i>
                      <span><?= e($entry['year'] ?? '') ?></span>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="tl-detail-text">
                  <p><?= e($entry['detail'] ?? $entry['event'] ?? '') ?></p>
                </div>
              </div>
            </div>

          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <!-- LEADERSHIP -->
    <?php if (!empty($d['leadership'])): ?>
    <section class="leadership-section">
      <div class="container">
        <div class="leadership-header reveal">
          <span class="section-eyebrow">Our Leaders</span>
          <h2>Campus Leadership</h2>
          <div class="header-underline"></div>
        </div>
        <div class="leadership-carousel">
          <button class="fac-arrow fac-prev" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
          <div class="leader-track-outer">
            <div class="leader-track">
              <?php foreach ($d['leadership'] as $i => $leader): ?>
              <div class="leader-card">
                <?php if (!empty($leader['image'])): ?>
                  <img class="leader-card-photo"
                       src="<?= e($leader['image']) ?>"
                       alt="<?= e($leader['image_alt'] ?? '') ?>"
                       style="object-position:<?= e($leader['image_position'] ?? '50% 20%') ?>" />
                <?php else: ?>
                  <div class="leader-card-empty"><i class="fa-solid fa-user-tie"></i></div>
                <?php endif; ?>
                <div class="leader-card-overlay"></div>
                <span class="leader-card-num"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></span>
                <div class="leader-card-info">
                  <div class="leader-card-name"><?= e($leader['name'] ?? '') ?></div>
                  <div class="leader-card-role"><?= e($leader['title'] ?? '') ?></div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <button class="fac-arrow fac-next" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
          <div class="fac-dots"></div>
        </div>
        
        
        
        <?php if (!empty($d['org_chart_url'])): ?>
        <div class="leader-org-wrap">
          <button class="leader-org-btn"
            onclick="openPDF([{label:'Organizational Chart',file:'<?= e($d['org_chart_url']) ?>'}],'Organizational Chart')">
            <i class="fa-solid fa-sitemap"></i> View Organizational Chart
          </button>
        </div>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>



    <!-- AFFILIATIONS -->
    <?php if (!empty($d['affiliations'])): ?>
    <section class="accred-banner">
      <div class="container">
        <div class="affiliations-header reveal" style="text-align:center;margin-bottom:50px;">
          <span class="section-eyebrow light">Partners &amp; Accreditors</span>
          <h2 style="font-family:var(--font-headings);font-size:clamp(1.6rem,3vw,2.2rem);font-weight:900;color:#fff;text-transform:uppercase;letter-spacing:2px;margin-bottom:12px;">Institutional Affiliations</h2>
          <div class="header-underline" style="margin:0 auto;background:linear-gradient(90deg,var(--gold),var(--maroon));"></div>
        </div>
        <div style="display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:5px 20px;">
          <?php foreach ($d['affiliations'] as $aff): ?>
          <div style="text-align:center;">
            <?php if (!empty($aff['image'])): ?>
              <img src="<?= e($aff['image']) ?>"
                   alt="<?= e($aff['image_alt'] ?? $aff['name'] ?? '') ?>"
                   style="height:240px;width:auto;max-width:640px;object-fit:contain;opacity:0.9;transition:opacity 0.3s;filter:drop-shadow(0 0 6px rgba(255,255,255,0.15));"
                   onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.9'"
                   onerror="this.style.display='none';this.nextElementSibling.style.display='inline'" />
              <span style="display:none;font-family:var(--font-headings);font-size:0.8rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,0.75);"><?= e($aff['name'] ?? '') ?></span>
            <?php else: ?>
              <span style="font-family:var(--font-headings);font-size:0.8rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,0.75);"><?= e($aff['name'] ?? '') ?></span>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>
    
    <script>
        (function () {
          var body = document.getElementById('hist-body');
          var btn  = document.getElementById('hist-read-more');
          if (body && btn && body.scrollHeight > body.offsetHeight + 4) {
            btn.style.display = 'flex';
          }
        })();
        
        function histToggle(btn) {
          var body = document.getElementById('hist-body');
          var open = body.classList.toggle('open');
          btn.innerHTML = open
            ? 'Read Less <i class="fa-solid fa-chevron-up"></i>'
            : 'Read More <i class="fa-solid fa-chevron-down"></i>';
        }
    </script>

<?php include('viewer-modal.php'); ?>
<?php include('footer.php'); ?>
<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
</body>
</html>