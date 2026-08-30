<?php
  if (!function_exists('cms_load')) require_once __DIR__ . '/cms-load.php';
  $ft = cms_load('footer');
  $ft_desc  = $ft['description'] ?? 'The Polytechnic University of the Philippines Maragondon Branch.';
  $ft_soc   = $ft['social']  ?? [];
  $ft_con   = $ft['contact'] ?? [];
  $ft_copy  = $ft['copyright'] ?? '2026 Polytechnic University of the Philippines. All Rights Reserved.';
?>

  <!-- BACK TO TOP -->
  <button id="back-to-top" aria-label="Back to top">
    <i class="fa-solid fa-chevron-up"></i>
  </button>

  <!-- FOOTER -->
  <footer class="site-footer">
    <div class="footer-top container">

      <div class="footer-col brand-col">
        <div class="footer-logo">
          <img src="assets/images/logo.png" alt="PUP Logo" />
          <div class="footer-brand-text">
            <span class="pup-text">PUP</span>
            <span class="maragondon-text">MARAGONDON</span>
          </div>
        </div>
        <p class="footer-desc"><?= e($ft_desc) ?></p>
        <div class="social-links">
          <?php if (!empty($ft_soc['facebook'])  && $ft_soc['facebook']  !== '#'): ?>
          <a href="<?= e($ft_soc['facebook']) ?>" aria-label="Facebook" target="_blank" rel="noopener"><i class="fa-brands fa-facebook-f"></i></a>
          <?php else: ?>
          <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
          <?php endif; ?>
          <?php if (!empty($ft_soc['twitter'])  && $ft_soc['twitter']  !== '#'): ?>
          <a href="<?= e($ft_soc['twitter']) ?>" aria-label="Twitter" target="_blank" rel="noopener"><i class="fa-brands fa-twitter"></i></a>
          <?php else: ?>
          <a href="#" aria-label="Twitter"><i class="fa-brands fa-twitter"></i></a>
          <?php endif; ?>
          <?php if (!empty($ft_soc['youtube'])  && $ft_soc['youtube']  !== '#'): ?>
          <a href="<?= e($ft_soc['youtube']) ?>" aria-label="YouTube" target="_blank" rel="noopener"><i class="fa-brands fa-youtube"></i></a>
          <?php else: ?>
          <a href="#" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
          <?php endif; ?>
          <?php if (!empty($ft_soc['linkedin']) && $ft_soc['linkedin'] !== '#'): ?>
          <a href="<?= e($ft_soc['linkedin']) ?>" aria-label="LinkedIn" target="_blank" rel="noopener"><i class="fa-brands fa-linkedin-in"></i></a>
          <?php else: ?>
          <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
          <?php endif; ?>
        </div>
      </div>

      <div class="footer-col">
        <h4 class="footer-heading">Quick Links</h4>
        <ul class="footer-list">
          <li><a href="index.php#home">Home</a></li>
          <li><a href="about.php">About PUPM</a></li>
          <li><a href="#">Campus News</a></li>
          <li><a href="#">Upcoming Events</a></li>
          <li><a href="#">Privacy Policy</a></li>
        </ul>
      </div>

      <div class="footer-col">
        <h4 class="footer-heading">Academic Programs</h4>
        <ul class="footer-list">
          <li><a href="bsee-program.php">BSEE</a></li>
          <li><a href="bsme-program.php">BSME</a></li>
          <li><a href="bsece-program.php">BSECE</a></li>
          <li><a href="bseden-program.php">BSEDEN</a></li>
          <li><a href="bsba-hrm-program.php">BSBA-HRM</a></li>
        </ul>
      </div>

      <div class="footer-col contact-col">
        <h4 class="footer-heading">Contact Us</h4>
        <ul class="footer-contact-list">
          <?php if (!empty($ft_con['address_line1'])): ?>
          <li>
            <i class="fa-solid fa-location-dot"></i>
            <span><?= e($ft_con['address_line1']) ?><br /><?= e($ft_con['address_line2'] ?? '') ?></span>
          </li>
          <?php endif; ?>
          <?php if (!empty($ft_con['phone'])): ?>
          <li>
            <i class="fa-solid fa-phone"></i>
            <span><?= e($ft_con['phone']) ?></span>
          </li>
          <?php endif; ?>
          <?php if (!empty($ft_con['email'])): ?>
          <li>
            <i class="fa-solid fa-envelope"></i>
            <span><?= e($ft_con['email']) ?></span>
          </li>
          <?php endif; ?>
        </ul>
      </div>

    </div>

    <div class="footer-bottom">
      <div class="container footer-bottom-inner">
        <p>&copy; <?= e($ft_copy) ?></p>
        <div class="footer-legal">
          <a href="#">Terms of Use</a>
          <a href="#">Privacy Policy</a>
        </div>
      </div>
    </div>
  </footer>
