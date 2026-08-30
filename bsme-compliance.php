<?php
  require_once('cms-load.php');
  $d = cms_load('bsme-compliance');
  $pageTitle = "BSME Compliance Report — PUP Maragondon";
  include('header.php');
?>

    <!-- HERO -->
    <section class="cr-hero">
      <div class="hero-overlay"></div>
      <i class="fa-solid fa-gear cr-hero-gear" aria-hidden="true"></i>
      <div class="cr-hero-content reveal">
        <div class="cr-eyebrow-light"><span></span><?= e($d['hero']['eyebrow'] ?? 'AACCUP ACCREDITATION SURVEY') ?><span></span></div>
        <h1 class="cr-hero-title"><?php
          $title = $d['hero']['title'] ?? 'BSME Compliance Report';
          echo e($title);
        ?></h1>
        <p><?= e($d['hero']['subtitle'] ?? '') ?></p>
      </div>
    </section>

    <!-- EXHIBIT GRID -->
    <section class="exhibit-section">
      <div class="container">
        <div class="section-intro reveal">
          <h2>Accreditation Exhibit Folders</h2>
          <p>Select an area below to view the official compliance documentation.</p>
        </div>
        <?php if (!function_exists('toRoman')) {
          function toRoman(int $n): string {
            $map = [1000=>'M',900=>'CM',500=>'D',400=>'CD',100=>'C',90=>'XC',
                    50=>'L',40=>'XL',10=>'X',9=>'IX',5=>'V',4=>'IV',1=>'I'];
            $r = '';
            foreach ($map as $v => $s) { while ($n >= $v) { $r .= $s; $n -= $v; } }
            return $r;
          }
        } ?>
        <div class="exhibit-grid compliance-grid">
          <?php foreach ($d['areas'] ?? [] as $i => $area):
            $num    = (int)($area['number'] ?? $i + 1);
            $roman  = toRoman($num);
          ?>
          <div class="exhibit-card compliance-card reveal" style="--delay:<?= round(0.05 + $i * 0.05, 2) ?>s">
            <div class="cc-soft-body" data-roman="<?= e($roman) ?>">
              <span class="cc-area-badge">Area <?= e($roman) ?></span>
              <div class="cc-soft-icon"><i class="fa-solid fa-file-lines"></i></div>
              <h3><?= e($area['title'] ?? '') ?></h3>
              <p class="exhibit-card-desc"><?= e($area['description'] ?? '') ?></p>
              <?php
                $pdfs = [];
                if (!empty($area['pdf']))
                  $pdfs[] = ['label' => $area['pdf_label'] ?? 'Document', 'file' => $area['pdf']];
                foreach ($area['pdfs'] ?? [] as $p)
                  if (!empty($p['file']) || !empty($p['children'])) $pdfs[] = $p;
              ?>
              <?php if (!empty($pdfs)): ?>
              <button class="btn-text"
                data-pdfs='<?= htmlspecialchars(json_encode($pdfs), ENT_QUOTES, 'UTF-8') ?>'
                data-title="<?= e($area['title'] ?? '') ?>"
                onclick="openPDF(JSON.parse(this.dataset.pdfs), this.dataset.title)">
                View Document <i class="fa-solid fa-arrow-right"></i>
              </button>
              <?php else: ?>
              <span class="btn-text-muted"><i class="fa-solid fa-hourglass-half"></i> Coming Soon</span>
              <?php endif; ?>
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
