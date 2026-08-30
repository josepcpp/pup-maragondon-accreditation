<?php
  // ── Active page detection ──────────────────────────────────────
  $currentPage       = basename($_SERVER['PHP_SELF']);
  $isProgram         = $currentPage === 'programs.php' || str_ends_with($currentPage, '-program.php');
  $isCompliance      = $currentPage === 'compliance.php' || str_ends_with($currentPage, '-compliance.php');
  $isTransparency    = in_array($currentPage, ['good-governance.php', 'accreditation-taskforce.php']);
  $isRecommendations = $currentPage === 'recommendations.php';

  // Helper: returns gold-color style if this page matches
  function activeStyle($page, $current) {
    return ($page === $current) ? ' style="color: var(--gold)"' : '';
  }
  function activeParentStyle($flag) {
    return $flag ? ' style="color: var(--gold)"' : '';
  }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) : 'PUP Maragondon Campus'; ?></title>
  <link rel="icon" type="image/png" href="assets/images/logo.png" />

  <link href="https://fonts.googleapis.com/css2?family=Lato:wght@400;700&family=Montserrat:wght@500;600;700&family=Open+Sans:wght@400;500;600&family=Roboto+Slab:wght@500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

  <?php if (isset($extraHead)) echo $extraHead; ?>

  <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__.'/style.css'); ?>" />
</head>
<body>

  <!-- SCROLL PROGRESS -->
  <div id="scroll-progress"></div>

  <!-- PAGE LOADER -->
  <div id="page-loader">
    <div class="loader-inner">
      <img src="assets/images/logo.png" alt="PUP Logo" class="loader-logo" />
      <div class="loader-bar"><div class="loader-progress"></div></div>
    </div>
  </div>

  <!-- HEADER / NAVBAR -->
  <header id="main-header">
    <a href="index.php" class="brand">
      <img src="assets/images/logo.png" alt="PUP Logo" />
      <div class="brand-text">
        <span class="main-title">Polytechnic University of the Philippines</span>
        <span class="sub-title">Maragondon Campus</span>
      </div>
    </a>

    <div class="hamburger" id="hamburger-menu">
      <span></span><span></span><span></span>
    </div>

    <nav class="nav-menu">
      <ul class="nav-list" id="nav-list">

        <li><a href="index.php"<?php echo activeStyle('index.php', $currentPage); ?>>Home</a></li>
        <li><a href="about.php"<?php echo activeStyle('about.php', $currentPage); ?>>About</a></li>
        <li><a href="certificate.php"<?php echo activeStyle('certificate.php', $currentPage); ?>>Certificate of Authenticity</a></li>

        <!-- Programs Under Survey -->
        <li class="dropdown">
          <a href="programs.php"<?php echo activeParentStyle($isProgram); ?>>Programs Under Survey ▼</a>
          <ul class="dropdown-menu">
            <li><a href="bsee-program.php"<?php echo activeStyle('bsee-program.php', $currentPage); ?>>BSEE</a></li>
            <li><a href="bsme-program.php"<?php echo activeStyle('bsme-program.php', $currentPage); ?>>BSME</a></li>
            <li><a href="bsece-program.php"<?php echo activeStyle('bsece-program.php', $currentPage); ?>>BSECE</a></li>
            <li><a href="bseden-program.php"<?php echo activeStyle('bseden-program.php', $currentPage); ?>>BSEDEN</a></li>
            <li><a href="bsba-hrm-program.php"<?php echo activeStyle('bsba-hrm-program.php', $currentPage); ?>>BSBA-HRM</a></li>
          </ul>
        </li>

        <!-- Compliance Report -->
        <li class="dropdown">
          <a href="compliance.php"<?php echo activeParentStyle($isCompliance); ?>>Compliance Report ▼</a>
          <ul class="dropdown-menu">
            <li><a href="bsee-compliance.php"<?php echo activeStyle('bsee-compliance.php', $currentPage); ?>>BSEE</a></li>
            <li><a href="bsme-compliance.php"<?php echo activeStyle('bsme-compliance.php', $currentPage); ?>>BSME</a></li>
            <li><a href="bsece-compliance.php"<?php echo activeStyle('bsece-compliance.php', $currentPage); ?>>BSECE</a></li>
            <li><a href="bseden-compliance.php"<?php echo activeStyle('bseden-compliance.php', $currentPage); ?>>BSEDEN</a></li>
            <li><a href="bsba-hrm-compliance.php"<?php echo activeStyle('bsba-hrm-compliance.php', $currentPage); ?>>BSBA-HRM</a></li>
          </ul>
        </li>

        <!-- Recommendations -->
        <li><a href="recommendations.php"<?php echo activeStyle('recommendations.php', $currentPage); ?>>Recommendations</a></li>

        <!-- Transparency -->
        <li class="dropdown">
          <a href="#"<?php echo activeParentStyle($isTransparency); ?>>Transparency ▼</a>
          <ul class="dropdown-menu">
            <li><a href="good-governance.php"<?php echo activeStyle('good-governance.php', $currentPage); ?>>Good Governance</a></li>
            <li><a href="accreditation-taskforce.php"<?php echo activeStyle('accreditation-taskforce.php', $currentPage); ?>>Accreditation Taskforce</a></li>
          </ul>
        </li>

        <!-- Exhibit -->
        <li class="dropdown">
          <a href="exhibit.php"<?php echo activeStyle('exhibit.php', $currentPage); ?>>Exhibit ▼</a>
          <ul class="dropdown-menu">
            <li><a href="exhibit.php#npc">NPC Certificate of Registration</a></li>
            <li><a href="exhibit.php#charter">Citizen's Charter</a></li>
            <li><a href="exhibit.php#privacy">Data Privacy Manual</a></li>
            <li><a href="exhibit.php#handbook">PUP Student Handbook</a></li>
            <li><a href="exhibit.php#brand">PUP Brand Guidelines</a></li>
            <li><a href="exhibit.php#devplan">University Development Plan</a></li>
            <li><a href="exhibit.php#panunumpa">Panunumpa ng Lingkod Bayan</a></li>
            <li><a href="exhibit.php#mission">Mission &amp; Vision</a></li>
            <li><a href="exhibit.php#logo">PUP Logo</a></li>
          </ul>
        </li>

      </ul>
    </nav>
  </header>
