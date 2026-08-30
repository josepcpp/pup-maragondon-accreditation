<?php
  require_once('cms-load.php');
  $d = cms_load('bsme-program');
  $pageTitle = "BSME Program — PUP Maragondon";
  include('header.php');

  $hero  = $d['hero']        ?? [];
  $desc  = $d['description'] ?? [];
  $obj   = $d['objectives']  ?? [];
  $avp   = $d['avp']         ?? [];
?>

    <!-- HERO -->
    <section class="bsme-prog-hero">
      <div class="hero-blueprint" aria-hidden="true"></div>
      <div class="hero-particles" aria-hidden="true">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
      </div>
      <div class="bsme-prog-hero-inner">
        <div class="bsme-prog-hero-text hero-animate" style="animation-delay:0.1s">
          <span class="bsme-prog-hero-eyebrow">
            <i class="fa-solid fa-gear"></i> <?= e($hero['eyebrow'] ?? '') ?>
          </span>
          <h1 class="bsme-prog-hero-title">
            <?= e($hero['title_line1'] ?? '') ?><br />in <span class="accent"><?= e($hero['title_accent'] ?? '') ?></span><br /><?= e($hero['title_line2'] ?? '') ?>
          </h1>
          <div class="bsme-prog-hero-subtitle"><?= e($hero['subtitle'] ?? '') ?></div>
          <p class="bsme-prog-hero-desc"><?= e($hero['description'] ?? '') ?></p>
          <div class="hero-cta-group">
            <a href="#program-desc" class="hero-cta-primary"><i class="fa-solid fa-circle-info"></i> Explore Program</a>
            <a href="#avp" class="hero-cta-secondary"><i class="fa-solid fa-play"></i> Watch AVP</a>
          </div>
        </div>
        <div class="bsme-hero-stats hero-animate" style="animation-delay:0.4s">
          <?php foreach ($hero['stats'] ?? [] as $stat): ?>
          <div class="hero-stat">
            <span class="hero-stat-num counter" data-target="<?= (int)($stat['target'] ?? 0) ?>">0</span>
            <span class="hero-stat-lbl"><?= e($stat['label'] ?? '') ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- NARRATIVES -->
    <section class="prog-section alt" id="narratives">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">Program Documentation</span>
          <h2>Narratives</h2>
          <p>Official narrative documentation of our program's commitment to Extension, Faculty Development, Instruction, and Library services.</p>
        </div>
        <?php
        $narr = $d['narratives'] ?? [];
        $narr_items = [
          ['key' => 'extension',           'icon' => 'fa-hands-helping',   'label' => 'Extension'],
          ['key' => 'faculty_development', 'icon' => 'fa-chalkboard-user', 'label' => 'Faculty Development'],
          ['key' => 'instruction',         'icon' => 'fa-book-open',       'label' => 'Instruction'],
          ['key' => 'library',             'icon' => 'fa-book',            'label' => 'Library'],
        ];
        ?>
        <div class="narr-tabs">
          <button class="narr-tab active" onclick="switchNarrTab('video', this)">
            <i class="fa-solid fa-play"></i> Video
          </button>
          <button class="narr-tab" onclick="switchNarrTab('docs', this)">
            <i class="fa-solid fa-file-lines"></i> Documents
          </button>
        </div>
        <!-- Video Tab -->
        <div id="narr-tab-video" class="narr-tab-panel">
          <div class="narr-grid">
            <?php foreach ($narr_items as $ni => $item):
              $n = $narr[$item['key']] ?? [];
              $ytId = yt_id($n['youtube_id'] ?? '');
              $caption = $n['caption'] ?? ($item['label'] . ' Narrative');
              $thumb = trim($n['thumbnail'] ?? '');
              $hasVideo = !empty($ytId);
              $thumbSrc = $thumb ?: ($hasVideo ? "https://img.youtube.com/vi/{$ytId}/maxresdefault.jpg" : '');
            ?>
            <div class="narr-card reveal<?= $hasVideo ? ' narr-has-video' : '' ?>" style="transition-delay:<?= $ni * 0.08 ?>s"<?= $hasVideo ? ' onclick="openNarrVideo(\'' . e($ytId) . '\',\'' . e($caption) . '\')"' : '' ?>>
              <div class="narr-thumb-wrap">
                <?php if ($thumbSrc): ?>
                <img class="narr-thumb" src="<?= e($thumbSrc) ?>" alt="<?= e($caption) ?>"
                  <?php if (!$thumb && $hasVideo): ?>onerror="this.src='https://img.youtube.com/vi/<?= e($ytId) ?>/hqdefault.jpg'"<?php endif; ?> />
                <?php if ($hasVideo): ?><div class="narr-play-btn"><i class="fa-solid fa-play"></i></div><?php endif; ?>
                <?php else: ?>
                <div class="narr-thumb narr-empty">
                  <i class="fa-solid <?= e($item['icon']) ?> narr-empty-icon"></i>
                  <span class="narr-empty-label">Video Coming Soon</span>
                </div>
                <?php endif; ?>
                <div class="narr-thumb-overlay"></div>
              </div>
              <div class="narr-meta">
                <span class="narr-category"><i class="fa-solid <?= e($item['icon']) ?>"></i> <?= e($item['label']) ?></span>
                <p class="narr-caption"><?= e($caption) ?></p>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <!-- Documents Tab -->
        <div id="narr-tab-docs" class="narr-tab-panel" style="display:none">
          <div class="narr-docs-grid">
                        <?php foreach ($narr_items as $ni => $item):
              $n = $narr[$item['key']] ?? [];
              $pdf = $n['pdf'] ?? '';
              $pdfLabel = $n['pdf_label'] ?? ($item['label'] . ' Narrative Document');
              $docCaption = $n['caption'] ?? ($item['label'] . ' Narrative');
              // Merge primary PDF + extra files/folders into one tab list (like exhibit.php)
              $pdfs = [];
              if (!empty(trim($pdf)))
                $pdfs[] = ['label' => $pdfLabel, 'file' => $pdf];
              foreach ($n['pdfs'] ?? [] as $p)
                if (!empty($p['file']) || !empty($p['children'])) $pdfs[] = $p;
              $hasDoc = !empty($pdfs);
              $pdfsAttr = htmlspecialchars(json_encode($pdfs), ENT_QUOTES, 'UTF-8');
            ?>
            <div class="crl-card reveal<?= $hasDoc ? '' : ' crl-card--disabled' ?>" style="transition-delay:<?= $ni * 0.08 ?>s"
              <?php if ($hasDoc): ?>role="button" tabindex="0" data-pdfs='<?= $pdfsAttr ?>' data-title="<?= e($docCaption) ?>" onclick="openPDF(JSON.parse(this.dataset.pdfs),this.dataset.title)" onkeydown="if(event.key==='Enter'||event.key===' ')openPDF(JSON.parse(this.dataset.pdfs),this.dataset.title)"<?php endif; ?>>

              <div class="crl-card-head">
                <div class="crl-head-icon"><i class="fa-solid fa-file-lines"></i></div>
                <div class="crl-head-text">
                  <span class="crl-code"><?= e($item['label']) ?></span>
                  <span class="crl-badge">Narrative</span>
                </div>
              </div>
              <div class="crl-card-body">
                <h3 class="crl-title"><?= e($docCaption) ?></h3>
                <div class="crl-divider"></div>
                <div class="crl-meta">
                  <i class="fa-solid <?= e($item['icon']) ?>"></i>
                  <span><?= $hasDoc ? 'Narrative Document' : 'Document Coming Soon' ?></span>
                </div>
              </div>
              <div class="crl-card-foot">
                <span class="crl-btn<?= $hasDoc ? '' : ' crl-btn--muted' ?>">
                  <?php if ($hasDoc): ?>View Document <i class="fa-solid fa-arrow-right crl-btn-arrow"></i><?php else: ?><i class="fa-solid fa-hourglass-half"></i> Coming Soon<?php endif; ?>
                </span>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- PROGRAM DESCRIPTION -->
    <section class="prog-section" id="program-desc">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">About the Program</span>
          <h2>Program Description</h2>
        </div>
        <div class="prog-desc-grid">
          <div class="prog-desc-text reveal-left">
            <h3>What is BSME?</h3>
            <?php foreach ($desc['paragraphs'] ?? [] as $para): ?>
              <p><?= e($para) ?></p>
            <?php endforeach; ?>
          </div>
          <div class="prog-highlight-box reveal-right">
            <h4><i class="fa-solid fa-clipboard-list" style="margin-right:8px"></i>Program Details</h4>
            <ul class="prog-info-list">
              <?php
              $icons = ['fa-graduation-cap','fa-clock','fa-book','fa-award','fa-certificate','fa-building','fa-map-pin'];
              foreach ($desc['details'] ?? [] as $k => $det): ?>
              <li class="prog-info-item">
                <i class="fa-solid <?= $icons[$k] ?? 'fa-circle' ?>"></i>
                <div>
                  <div class="prog-info-label"><?= e($det['label'] ?? '') ?></div>
                  <div class="prog-info-value"><?= e($det['value'] ?? '') ?></div>
                </div>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    </section>
    
        <!-- MESSAGE FROM THE PROGRAM CHAIR -->
    <?php $chairVid = yt_id($d['chair']['video_url'] ?? ''); ?>
    <section class="director-section" id="chair-message">
      <div class="container director-container">
        <div class="director-image-wrapper reveal-left">
          <div class="director-img-frame">
            <img src="<?= e($d['chair']['image'] ?? '') ?>"
                 alt="<?= e($d['chair']['image_alt'] ?? 'Program Chair') ?>"
                 class="director-img"
                 style="object-position:<?= e($d['chair']['image_position'] ?? '50% 20%') ?>"
                 onerror="this.style.display='none'" />
          </div>
          <div class="director-accent-block" aria-hidden="true"></div>
          <?php if ($chairVid): ?>
          <button class="director-watch-btn" onclick="openNarrVideo('<?= e($chairVid) ?>', 'Message from the Program Chair')">
            <i class="fa-solid fa-play"></i> Watch Message
          </button>
          <?php endif; ?>
        </div>
        <div class="director-text-content reveal-right">
          <div class="director-header">
            <span class="section-eyebrow">A Word From Leadership</span>
            <h2>MESSAGE FROM THE PROGRAM CHAIR</h2>
            <div class="header-underline"></div>
          </div>
          <div class="director-body">
            <?php foreach ($d['chair']['paragraphs'] ?? [] as $para): ?>
              <p><?= e($para) ?></p>
            <?php endforeach; ?>
          </div>
          <div class="director-signature">
            <div class="signature-line"></div>
            <span class="director-name"><?= e($d['chair']['name'] ?? '') ?></span>
            <span class="director-title"><?= e($d['chair']['title'] ?? '') ?></span>
          </div>
        </div>
      </div>
    </section>



    <!-- PROGRAM OBJECTIVES -->
    <section class="prog-section alt" id="objectives">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">Educational Outcomes</span>
          <h2>Program Objectives &amp; Student Outcomes</h2>
          <p><?= e($obj['intro'] ?? '') ?></p>
        </div>
        <div class="peo-so-grid">
          <div class="peo-card reveal-left">
            <h3><i class="fa-solid fa-bullseye"></i> Program Educational Objectives (PEOs)</h3>
            <ul class="peo-so-list">
              <?php foreach ($obj['peos'] ?? [] as $peo): ?>
              <li class="peo-so-item">
                <span class="peo-badge"><?= e($peo['code'] ?? '') ?></span>
                <span><?= e($peo['text'] ?? '') ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
          <div class="so-card reveal-right">
            <h3><i class="fa-solid fa-list-check"></i> Student Outcomes (SOs)</h3>
            <ul class="peo-so-list">
              <?php foreach ($obj['sos'] ?? [] as $so): ?>
              <li class="peo-so-item">
                <span class="peo-badge" style="background:#c8a200"><?= e($so['code'] ?? '') ?></span>
                <span><?= e($so['text'] ?? '') ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    </section>

    <!-- AVP VIDEO -->
    <section class="prog-section dark" id="avp">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">Official Presentation</span>
          <h2>BSME Audio-Visual Presentation</h2>
          <p>Watch the official AVP of the Bachelor of Science in Mechanical Engineering program — showcasing our facilities, faculty, students, and engineering excellence.</p>
        </div>
        <div class="avp-wrapper reveal">
          <div class="avp-placeholder" id="avp-placeholder" onclick="loadAVP()">
            <div class="avp-play-btn"><i class="fa-solid fa-play"></i></div>
            <div class="avp-placeholder-text">
              <h4>BSME Program AVP</h4>
              <p>PUP Maragondon — College of Engineering and Architecture</p>
            </div>
          </div>
          <div class="avp-iframe-wrap" id="avp-iframe-wrap"></div>
          <div class="avp-caption"><i class="fa-solid fa-film"></i> <?= e($avp['caption'] ?? '') ?></div>
        </div>
      </div>
    </section>

    <!-- GALLERY -->
    <section class="prog-section" id="gallery">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">Life in BSME</span>
          <h2>Program Gallery</h2>
          <p>A glimpse into the BSME experience — hands-on laboratory work, campus activities, engineering projects, and student life at PUP Maragondon.</p>
        </div>
        <div class="gallery-grid reveal">
          <?php foreach ($d['gallery'] ?? [] as $photo): ?>
          <div class="gallery-item">
            <img src="<?= e($photo['image'] ?? '') ?>"
                 alt="<?= e($photo['alt'] ?? '') ?>"
                 onerror="this.src='https://placehold.co/800x440/800000/FFD700?text=Gallery+Photo'" />
            <div class="gallery-overlay">
              <div class="gallery-overlay-text"><?= e($photo['label'] ?? '') ?></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- ALUMNI -->
    <section class="prog-section dark" id="alumni">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">Success Stories</span>
          <h2>Notable Graduates</h2>
          <p>Hear from our BSME graduates — engineers who have gone on to build remarkable careers across the Philippines and around the world.</p>
        </div>
        <div class="alumni-grid">
          <?php foreach ($d['alumni'] ?? [] as $i => $alum): ?>
          <div class="alumni-card reveal" style="transition-delay:<?= $i * 0.1 ?>s">
            <?php
              $ytAlumId = yt_id($alum['video_url'] ?? '');
              $alumThumb = !empty($alum['photo']) ? $alum['photo']
                         : ($ytAlumId ? "https://img.youtube.com/vi/{$ytAlumId}/maxresdefault.jpg" : '');
            ?>
            <div class="alumni-video-thumb" onclick="openAlumniVideo('<?= e($alum['video_url'] ?? '') ?>','<?= e($alum['video_title'] ?? ($alum['name'] ?? '')) ?>')">
              <?php if ($alumThumb): ?>
              <img src="<?= e($alumThumb) ?>" alt="<?= e($alum['name'] ?? '') ?>"
                   <?php if ($ytAlumId && empty($alum['photo'])): ?>onerror="this.src='https://img.youtube.com/vi/<?= e($ytAlumId) ?>/hqdefault.jpg'"<?php endif; ?> />
              <?php endif; ?>
              <div class="alumni-play"><i class="fa-solid fa-play"></i></div>
            </div>

            <div class="alumni-card-body">
              <p class="alumni-quote">"<?= e($alum['quote'] ?? '') ?>"</p>
              <div class="alumni-info">
                <div class="alumni-avatar"><i class="fa-solid fa-user"></i></div>
                <div>
                  <span class="alumni-name"><?= e($alum['name'] ?? '') ?></span>
                  <span class="alumni-role"><?= e($alum['role'] ?? '') ?></span>
                  <span class="alumni-batch"><?= e($alum['batch'] ?? '') ?></span>
                </div>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- Alumni Video Modal -->
    <div id="alumni-modal" style="position:fixed;inset:0;background:rgba(0,0,0,0.85);backdrop-filter:blur(8px);z-index:2000;display:flex;align-items:center;justify-content:center;padding:20px;opacity:0;visibility:hidden;transition:opacity .35s,visibility .35s;">
      <div style="background:#000;border-radius:16px;overflow:hidden;width:100%;max-width:840px;box-shadow:0 32px 80px rgba(0,0,0,0.6);transform:scale(0.95);transition:transform .35s var(--ease-out);" id="alumni-modal-box">
        <div style="background:linear-gradient(135deg,var(--maroon),var(--maroon-deep));padding:14px 20px;display:flex;align-items:center;justify-content:space-between;">
          <h4 id="alumni-modal-title" style="font-family:var(--font-headings);color:#fff;font-size:0.95rem;font-weight:700;"></h4>
          <button onclick="closeAlumniVideo()" style="background:rgba(255,255,255,0.15);border:none;color:#fff;width:34px;height:34px;border-radius:50%;cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="alumni-modal-body" style="aspect-ratio:16/9"></div>
      </div>
    </div>

    <!-- FACULTY -->
    <section class="prog-section alt" id="faculty">
      <div class="prog-section-inner">
        <div class="prog-section-header reveal">
          <span class="prog-eyebrow">Meet the Team</span>
          <h2>Faculty Members</h2>
          <p>Our dedicated team of licensed Mechanical Engineers and engineering educators bring decades of industry and academic experience to the BSME program.</p>
        </div>
        <div class="faculty-carousel">
          <button class="fac-arrow fac-prev" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
          <div class="fac-track-wrap">
            <div class="fac-track">
              <?php foreach ($d['faculty'] ?? [] as $fac): ?>
              <div class="faculty-card faculty-ticker-card">
                <div class="faculty-photo-wrap">
                  <?php if (!empty($fac['photo'])): ?>
                  <img src="<?= e($fac['photo']) ?>" alt="<?= e($fac['photo_alt'] ?? $fac['name'] ?? '') ?>" style="object-position:<?= e($fac['photo_position'] ?? '50% 20%') ?>" onerror="this.style.display='none'" />
                  <?php endif; ?>
                  <div class="faculty-photo-placeholder"><i class="fa-solid fa-user-tie"></i></div>
                </div>
                <div class="faculty-card-body">
                  <div class="faculty-name"><?= e($fac['name'] ?? '') ?></div>
                  <div class="faculty-title"><?= e($fac['title'] ?? '') ?></div>
                  <?php foreach ($fac['specializations'] ?? [] as $spec): ?>
                    <span class="faculty-spec-tag"><?= e($spec) ?></span>
                  <?php endforeach; ?>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <button class="fac-arrow fac-next" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
          <div class="fac-dots"></div>
        </div>
      </div>
    </section>

<?php include('viewer-modal.php'); ?>
<?php include('footer.php'); ?>

<script src="main.js?v=<?php echo filemtime(__DIR__.'/main.js'); ?>"></script>
<script>
  const AVP_YT_ID = <?= json_encode(yt_id($avp['youtube_id'] ?? '')) ?>;

  function loadAVP() {
    const placeholder = document.getElementById("avp-placeholder");
    const iframeWrap  = document.getElementById("avp-iframe-wrap");
    iframeWrap.innerHTML = `<iframe src="https://www.youtube.com/embed/${AVP_YT_ID}?autoplay=1&rel=0&showinfo=0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen style="width:100%;height:100%;border:none;display:block;"></iframe>`;
    placeholder.style.display = "none";
    iframeWrap.classList.add("active");
  }

  function openAlumniVideo(raw, title) {
    var id = _ytId(raw);
    var src = 'https://www.youtube.com/embed/' + id;
    const modal    = document.getElementById("alumni-modal");
    const modalBox = document.getElementById("alumni-modal-box");
    document.getElementById("alumni-modal-title").textContent = title;
    document.getElementById("alumni-modal-body").innerHTML = `<iframe src="${src}?autoplay=1&rel=0" style="width:100%;height:100%;border:none;display:block;" allow="autoplay; fullscreen" allowfullscreen></iframe>`;
    modal.style.opacity = "1"; modal.style.visibility = "visible";
    modalBox.style.transform = "scale(1)";
    document.body.style.overflow = "hidden";
  }

  function closeAlumniVideo() {
    const modal    = document.getElementById("alumni-modal");
    const modalBox = document.getElementById("alumni-modal-box");
    modal.style.opacity = "0"; modal.style.visibility = "hidden";
    modalBox.style.transform = "scale(0.95)";
    document.body.style.overflow = "";
    setTimeout(() => { document.getElementById("alumni-modal-body").innerHTML = ""; }, 350);
  }
</script>
</body>
</html>
