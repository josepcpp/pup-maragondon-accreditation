/* ============================================================
   PUP MARAGONDON — UNIFIED SCRIPT (main.js)
   Combines: script.js + compliance-script.js
   ============================================================ */

/* ── Guard: only run nav/header logic when elements exist ─── */
const hamburger = document.getElementById("hamburger-menu");
const navList   = document.getElementById("nav-list");
const header    = document.getElementById("main-header");
const dropdowns = document.querySelectorAll(".dropdown");

if (hamburger && navList) {
  hamburger.addEventListener("click", () => {
    navList.classList.toggle("active");
    hamburger.classList.toggle("open");
  });
}

if (dropdowns.length) {
  dropdowns.forEach((dropdown) => {
    const toggle = dropdown.querySelector("a");
    if (!toggle) return;
    toggle.addEventListener("click", (e) => {
      if (window.innerWidth <= 1024) {
        e.preventDefault();
        dropdowns.forEach((d) => { if (d !== dropdown) d.classList.remove("active"); });
        dropdown.classList.toggle("active");
      }
    });
  });
}


/* ── Smooth scroll ────────────────────────────────────────── */
document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
  anchor.addEventListener("click", function (e) {
    const target = document.querySelector(this.getAttribute("href"));
    if (target) {
      e.preventDefault();
      const top = target.getBoundingClientRect().top + window.scrollY - 70;
      window.scrollTo({ top, behavior: "smooth" });
      if (navList)   navList.classList.remove("active");
      if (hamburger) hamburger.classList.remove("open");
      dropdowns.forEach((d) => d.classList.remove("active"));
    }
  });
});

/* ── Scroll-reveal (unified — handles all reveal classes) ─── */
const revealObserver = new IntersectionObserver(
  (entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        const delay = entry.target.style.getPropertyValue("--delay") || "0s";
        setTimeout(() => {
          entry.target.classList.add("visible");
        }, parseFloat(delay) * 1000);
        revealObserver.unobserve(entry.target);
      }
    });
  },
  { threshold: 0.1, rootMargin: "0px 0px -50px 0px" }
);

document
  .querySelectorAll(".reveal, .reveal-left, .reveal-right, .reveal-scale, .stagger-child")
  .forEach((el) => revealObserver.observe(el));

/* ── Parallax hero ────────────────────────────────────────── */
const heroSection = document.querySelector(".hero-section");
if (heroSection) {
  window.addEventListener("scroll", () => {
    heroSection.style.backgroundPositionY = `calc(50% + ${window.scrollY * 0.3}px)`;
  }, { passive: true });
}

/* ── Counter animation ────────────────────────────────────── */
function animateCounter(el) {
  const target   = parseInt(el.getAttribute("data-target"), 10);
  const raw      = el.hasAttribute("data-raw");
  const duration = 1800;
  const step     = target / (duration / 16);
  let current    = 0;
  const timer = setInterval(() => {
    current += step;
    if (current >= target) { current = target; clearInterval(timer); }
    el.textContent = raw ? Math.floor(current) : Math.floor(current).toLocaleString();
  }, 16);
}


const counterObserver = new IntersectionObserver(
  (entries) => entries.forEach((e) => {
    if (e.isIntersecting) {
      animateCounter(e.target);
      counterObserver.unobserve(e.target);
    }
  }),
  { threshold: 0.5 }
);
document.querySelectorAll(".counter").forEach((el) => counterObserver.observe(el));

/* ── Cursor glow ──────────────────────────────────────────── */
const cursor = document.createElement("div");
cursor.classList.add("cursor-glow");
document.body.appendChild(cursor);
let mouseX = 0, mouseY = 0, curX = 0, curY = 0;
document.addEventListener("mousemove", (e) => { mouseX = e.clientX; mouseY = e.clientY; });
(function animateCursor() {
  curX += (mouseX - curX) * 0.12;
  curY += (mouseY - curY) * 0.12;
  cursor.style.left = curX + "px";
  cursor.style.top  = curY + "px";
  requestAnimationFrame(animateCursor);
})();

/* ── Hero stagger entrance ────────────────────────────────── */
window.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll(".hero-content > *").forEach((el, i) => {
    el.style.animationDelay = `${0.1 + i * 0.3}s`;
    el.classList.add("hero-animate");
  });
  document.querySelectorAll(".stagger-parent").forEach((parent) => {
    parent.querySelectorAll(".stagger-child").forEach((child, i) => {
      child.style.transitionDelay = `${i * 0.11}s`;
    });
  });
});

/* ── Magnetic buttons ─────────────────────────────────────── */
document.querySelectorAll(".btn-explore, .btn-access, .btn-outline").forEach((btn) => {
  btn.addEventListener("mousemove", (e) => {
    const r = btn.getBoundingClientRect();
    const x = (e.clientX - r.left - r.width  / 2) * 0.2;
    const y = (e.clientY - r.top  - r.height / 2) * 0.2;
    btn.style.transform = `translate(${x}px, ${y}px) translateY(-3px)`;
  });
  btn.addEventListener("mouseleave", () => { btn.style.transform = ""; });
});

/* ── Card tilt ────────────────────────────────────────────── */
document.querySelectorAll(".program-card").forEach((card) => {
  card.addEventListener("mousemove", (e) => {
    const r = card.getBoundingClientRect();
    const x = (e.clientX - r.left) / r.width  - 0.5;
    const y = (e.clientY - r.top)  / r.height - 0.5;
    card.style.transform = `perspective(900px) rotateY(${x * 9}deg) rotateX(${-y * 9}deg) translateY(-8px) scale(1.02)`;
  });
  card.addEventListener("mouseleave", () => { card.style.transform = ""; });
});

/* ── 3D exhibit card tilt ─────────────────────────────────── */
document.querySelectorAll(".exhibit-card").forEach((card) => {
  card.addEventListener("mousemove", (e) => {
    const r = card.getBoundingClientRect();
    const x = ((e.clientX - r.left) / r.width  - 0.5) * 14;
    const y = ((e.clientY - r.top)  / r.height - 0.5) * 14;
    card.style.transform = `perspective(800px) rotateY(${x}deg) rotateX(${-y}deg) translateZ(10px)`;
  });
  card.addEventListener("mouseleave", () => {
    card.style.transform = "perspective(800px) rotateX(0) rotateY(0) translateZ(0)";
  });
});

/* ── VMV / Leader / Faculty card entrance via IntersectionObserver ── */
const cardObserver = new IntersectionObserver(
  (entries) => entries.forEach((e) => {
    if (e.isIntersecting) { e.target.classList.add("visible"); cardObserver.unobserve(e.target); }
  }),
  { threshold: 0.1 }
);
document.querySelectorAll(".vmv-card, .leader-card, .faculty-card, .exhibit-card").forEach((el) => cardObserver.observe(el));

/* ── Scroll progress bar ──────────────────────────────────── */
const scrollProgress = document.getElementById("scroll-progress");
if (scrollProgress) {
  window.addEventListener("scroll", () => {
    const total   = document.documentElement.scrollHeight - window.innerHeight;
    const current = window.scrollY;
    scrollProgress.style.width = (total > 0 ? (current / total) * 100 : 0) + "%";
  }, { passive: true });
}

/* ── Back to top ──────────────────────────────────────────── */
const backToTop = document.getElementById("back-to-top");
if (backToTop) {
  window.addEventListener("scroll", () => {
    backToTop.classList.toggle("visible", window.scrollY > 400);
  });
  backToTop.addEventListener("click", () => window.scrollTo({ top: 0, behavior: "smooth" }));
}

/* ── Timeline accordion (about.html) ─────────────────────── */
document.querySelectorAll(".tl-card").forEach((card) => {
  card.addEventListener("click", () => {
    const item    = card.closest(".tl-item");
    const isActive = item.classList.contains("active");
    document.querySelectorAll(".tl-item").forEach((i) => i.classList.remove("active", "dimmed"));
    if (!isActive) {
      item.classList.add("active");
      document.querySelectorAll(".tl-item").forEach((i) => {
        if (i !== item) i.classList.add("dimmed");
      });
    }
  });
});

/* ── Page loader ──────────────────────────────────────────── */
function hideLoader() {
  const loader = document.getElementById("page-loader");
  if (loader) loader.classList.add("loaded");
}
window.addEventListener("load", () => setTimeout(hideLoader, 300));
setTimeout(hideLoader, 2500);

/* ============================================================
   PDF VIEWER — Flipbook (all pages)
   CSS + JS are pre-fetched in the background immediately when
   main.js is parsed. By the time the user clicks "View
   Document", the libraries are already loaded — near-instant.
   ============================================================ */

var _fbDepsReady  = false;
var _fbDepsQueue  = [];
var _fbDepsFailed = false;

(function _prefetchFlipbookDeps() {
  function _drainFbQueue() {
    _fbDepsReady = true;
    var cb;
    while ((cb = _fbDepsQueue.shift())) cb();
  }
  /* CSS — non-blocking, inject right away */
  ["https://cdn.jsdelivr.net/npm/@dearhive/dearflip-jquery-flipbook/dflip/css/dflip.min.css",
   "https://cdn.jsdelivr.net/npm/@dearhive/dearflip-jquery-flipbook/dflip/css/themify-icons.min.css"]
    .forEach(function (href) {
      var l = document.createElement("link");
      l.rel = "stylesheet"; l.href = href;
      document.head.appendChild(l);
    });
  /* jQuery → then DearFlip, start downloading immediately */
  var jq = document.createElement("script");
  jq.src = "https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js";
  jq.onerror = function () { _fbDepsFailed = true; _drainFbQueue(); };
  jq.onload = function () {
    var df = document.createElement("script");
    df.src = "https://cdn.jsdelivr.net/npm/@dearhive/dearflip-jquery-flipbook/dflip/js/dflip.min.js";
    df.onerror = function () { _fbDepsFailed = true; _drainFbQueue(); };
    df.onload  = _drainFbQueue;
    document.head.appendChild(df);
  };
  document.head.appendChild(jq);
}());

function _loadFlipbookDeps(callback) {
  if (_fbDepsReady) { callback(); return; }
  _fbDepsQueue.push(callback);
}

var _currentPdfs = [];

function _esc(s) {
  return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function openPDF(pdfsOrPath, title) {
  var raw = typeof pdfsOrPath === 'string'
    ? [{label: title || 'Document', file: pdfsOrPath}]
    : (Array.isArray(pdfsOrPath) ? pdfsOrPath : []);

  var flat = [];
  raw.forEach(function(p) {
    if (p.children && p.children.length)
      p.children.forEach(function(c) { if (c.file) flat.push(c); });
    else if (p.file)
      flat.push(p);
  });
  if (!flat.length) return;
  _currentPdfs = flat;

  var overlay = document.getElementById('pdf-modal-overlay');
  var titleEl = document.getElementById('modal-doc-name');
  var body    = document.getElementById('modal-body');
  var sidebar = document.getElementById('pdf-modal-sidebar');
  var modal   = overlay && overlay.querySelector('.pdf-modal');
  if (!overlay) return;

  if (titleEl) titleEl.textContent = title || flat[0].label;
  if (modal)   modal.classList.add('flipbook-mode');
  overlay.classList.add('flipbook-open', 'open');
  document.body.style.overflow = 'hidden';

  if (sidebar) {
    var hasGroups = raw.some(function(p) { return p.children && p.children.length; });
    if (flat.length > 1 || hasGroups) {
      var k = 0;
      sidebar.innerHTML = raw.map(function(p) {
        if (p.children && p.children.length) {
          var isFirst = (k === 0);
          var subHtml = p.children.filter(function(c) { return c.file; }).map(function(c) {
            var idx = k++;
            return '<button class="pdf-subtab-btn' + (idx === 0 ? ' active' : '') + '" ' +
                   'onclick="switchPDFTab(this,' + idx + ')">' +
                   '<i class="fa-solid fa-file-lines"></i>' +
                   '<span>' + _esc(c.label) + '</span>' +
                   '</button>';
          }).join('');
          return '<div class="pdf-tab-group' + (isFirst ? ' open' : '') + '">' +
                 '<button class="pdf-group-hdr" onclick="togglePDFGroup(this)">' +
                 '<i class="fa-solid fa-folder-open pdf-grp-icon"></i>' +
                 '<span>' + _esc(p.label) + '</span>' +
                 '<i class="fa-solid fa-chevron-down pdf-grp-chevron"></i>' +
                 '</button>' +
                 '<div class="pdf-group-body">' + subHtml + '</div>' +
                 '</div>';
        } else if (p.file) {
          var idx = k++;
          return '<button class="pdf-tab-btn' + (idx === 0 ? ' active' : '') + '" ' +
                 'onclick="switchPDFTab(this,' + idx + ')">' +
                 '<i class="fa-solid fa-file-lines"></i>' +
                 '<span>' + _esc(p.label) + '</span>' +
                 '</button>';
        }
        return '';
      }).join('');
      sidebar.classList.add('visible');
    } else {
      sidebar.innerHTML = '';
      sidebar.classList.remove('visible');
    }
  }

  _loadFlipbook(flat[0].file, body);
}

function _iframeFallback(path, body) {
  body.innerHTML =
    '<iframe src="' + path + '#toolbar=1" ' +
    'style="width:100%;height:calc(100vh - 62px);border:none;background:#f0f0f0;" ' +
    'allowfullscreen></iframe>';
}

function _loadFlipbook(path, body) {
  if (!body) body = document.getElementById('modal-body');
  body.innerHTML =
    '<div class="flipbook-spinner"><i class="fa-solid fa-book-open"></i><span>Opening flipbook…</span></div>' +
    '<div id="df-flipbook"></div>';

  _loadFlipbookDeps(function() {
    var spinner = body.querySelector('.flipbook-spinner');
    if (spinner) {
      spinner.style.transition = 'opacity .3s';
      spinner.style.opacity    = '0';
      setTimeout(function() { if (spinner) spinner.style.display = 'none'; }, 300);
    }

    /* Fall back to native iframe if flipbook libs failed or aren't available */
    if (_fbDepsFailed ||
        typeof jQuery === 'undefined' ||
        typeof jQuery.fn.flipBook !== 'function') {
      _iframeFallback(path, body);
      return;
    }

    var fb = jQuery('#df-flipbook');
    if (fb.length) {
      try { var inst = fb.data('dflip'); if (inst && inst.dispose) inst.dispose(); } catch(e) {}
    }
    var encodedPath = path.split('/').map(function(seg) { return encodeURIComponent(seg); }).join('/');
    try {
      jQuery('#df-flipbook').flipBook(encodedPath, {
        webgl:           true,
        autoPlay:        false,
        singlePageMode:  0,
        height:          Math.max(window.innerHeight - 62, 500),
        backgroundColor: 'transparent',
        duration:        900,
        soundEnable:     false,
      });
    } catch(err) {
      _iframeFallback(path, body);
    }
  });
}

function switchPDFTab(btn, idx) {
  if (!_currentPdfs[idx]) return;
  var sidebar = document.getElementById('pdf-modal-sidebar');
  if (sidebar) {
    sidebar.querySelectorAll('.pdf-tab-btn, .pdf-subtab-btn').forEach(function(b) { b.classList.remove('active'); });
    btn.classList.add('active');
  }
  _loadFlipbook(_currentPdfs[idx].file, document.getElementById('modal-body'));
}

function togglePDFGroup(hdrBtn) {
  var group = hdrBtn.parentElement;
  var isOpen = group.classList.contains('open');
  group.classList.toggle('open', !isOpen);
  var icon = hdrBtn.querySelector('.pdf-grp-icon');
  if (icon) icon.className = 'fa-solid ' + (isOpen ? 'fa-folder' : 'fa-folder-open') + ' pdf-grp-icon';
}

function closePDF() {
  _currentPdfs = [];
  var overlay = document.getElementById('pdf-modal-overlay');
  var modal   = document.querySelector('.pdf-modal');
  var sidebar = document.getElementById('pdf-modal-sidebar');
  if (overlay) overlay.classList.remove('open', 'flipbook-open');
  if (modal)   modal.classList.remove('flipbook-mode');
  if (sidebar) { sidebar.classList.remove('visible'); sidebar.innerHTML = ''; }
  if (typeof jQuery !== 'undefined') {
    var fb = jQuery('#df-flipbook');
    if (fb.length) {
      try { var inst = fb.data('dflip'); if (inst && inst.dispose) inst.dispose(); } catch(e) {}
    }
  }
  var body = document.getElementById('modal-body');
  if (body) setTimeout(function() { body.innerHTML = ''; }, 400);
  document.body.style.overflow = '';
}


/* Close overlay on backdrop click */
const pdfOverlay = document.getElementById("pdf-modal-overlay");
if (pdfOverlay) {
  pdfOverlay.addEventListener("click", (e) => {
    if (e.target === pdfOverlay) closePDF();
  });
}

/* Resize flipbook when the window resizes */
let _fbResizeTimer;
window.addEventListener("resize", function () {
  clearTimeout(_fbResizeTimer);
  _fbResizeTimer = setTimeout(function () {
    if (typeof jQuery === "undefined") return;
    const fb = jQuery("#df-flipbook");
    if (!fb.length) return;
    const inst = fb.data("dflip");
    if (inst && typeof inst.resize === "function") inst.resize();
  }, 250);
});

/* ── Global Escape key — closes any open modal ────────────── */
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") {
    closePDF();
    closeNarrVideo();
    if (typeof closeAlumniVideo === "function") closeAlumniVideo();
  }
});

/* ── Alumni modal backdrop click ─────────────────────────── */
document.addEventListener("DOMContentLoaded", function () {
  var am = document.getElementById("alumni-modal");
  if (am) am.addEventListener("click", function (e) {
    if (e.target === am && typeof closeAlumniVideo === "function") closeAlumniVideo();
  });
});

/* ── Faculty Carousel ─────────────────────────────────────── */
(function () {
  document.querySelectorAll(".faculty-carousel").forEach(function (carousel) {
    const track    = carousel.querySelector(".fac-track");
    const cards    = track ? Array.from(track.children) : [];
    const prevBtn  = carousel.querySelector(".fac-prev");
    const nextBtn  = carousel.querySelector(".fac-next");
    const dotsWrap = carousel.querySelector(".fac-dots");
    if (!track || !cards.length) return;

    let current = 0;

    function getVisible() {
      return window.innerWidth <= 560 ? 1 : window.innerWidth <= 900 ? 2 : 3;
    }

    function buildDots() {
      if (!dotsWrap) return;
      const visible = getVisible();
      const total   = Math.max(1, cards.length - visible + 1);
      dotsWrap.innerHTML = '';
      for (let i = 0; i < total; i++) {
        const dot = document.createElement('button');
        dot.className = 'fac-dot' + (i === current ? ' active' : '');
        dot.setAttribute('aria-label', 'Go to slide ' + (i + 1));
        dot.addEventListener('click', function () { goTo(i); });
        dotsWrap.appendChild(dot);
      }
    }

    function goTo(index) {
      const visible = getVisible();
      const max     = Math.max(0, cards.length - visible);
      current = Math.max(0, Math.min(index, max));
      const cardW   = cards[0] ? cards[0].getBoundingClientRect().width : 0;
      const gap     = 20;
      track.style.transform = 'translateX(-' + current * (cardW + gap) + 'px)';
      if (prevBtn) prevBtn.disabled = current === 0;
      if (nextBtn) nextBtn.disabled = current >= max;
      dotsWrap && dotsWrap.querySelectorAll('.fac-dot').forEach(function (d, i) {
        d.classList.toggle('active', i === current);
      });
    }

    if (prevBtn) prevBtn.addEventListener('click', function () { goTo(current - 1); });
    if (nextBtn) nextBtn.addEventListener('click', function () { goTo(current + 1); });

    /* Touch swipe */
    var touchStartX = 0;
    track.addEventListener('touchstart', function (e) { touchStartX = e.touches[0].clientX; }, { passive: true });
    track.addEventListener('touchend', function (e) {
      var diff = touchStartX - e.changedTouches[0].clientX;
      if (Math.abs(diff) > 40) goTo(current + (diff > 0 ? 1 : -1));
    }, { passive: true });

    /* Rebuild on resize */
    window.addEventListener('resize', function () { buildDots(); goTo(current); });

    buildDots();
    goTo(0);
  });
})();

/* ── Leadership Carousel ──────────────────────────────────────── */
(function () {
  var carousel = document.querySelector('.leadership-carousel');
  if (!carousel) return;
  var track    = carousel.querySelector('.leader-track');
  var cards    = track ? Array.from(track.children) : [];
  var prevBtn  = carousel.querySelector('.fac-prev');
  var nextBtn  = carousel.querySelector('.fac-next');
  var dotsWrap = carousel.querySelector('.fac-dots');
  if (!track || !cards.length) return;
  var current = 0;

  function getVisible() {
    return window.innerWidth <= 520 ? 1
         : window.innerWidth <= 768 ? 2
         : window.innerWidth <= 1100 ? 3 : 4;
  }

  function buildDots() {
    if (!dotsWrap) return;
    var visible = getVisible();
    var total = Math.max(1, cards.length - visible + 1);
    dotsWrap.innerHTML = '';
    for (var i = 0; i < total; i++) {
      var dot = document.createElement('button');
      dot.className = 'fac-dot' + (i === current ? ' active' : '');
      dot.setAttribute('aria-label', 'Go to slide ' + (i + 1));
      dot.addEventListener('click', (function (idx) { return function () { goTo(idx); }; })(i));
      dotsWrap.appendChild(dot);
    }
  }

  function goTo(index) {
    var visible = getVisible();
    var max = Math.max(0, cards.length - visible);
    current = Math.max(0, Math.min(index, max));
    var cardW = cards[0] ? cards[0].getBoundingClientRect().width : 0;
    var gap = 20;
    track.style.transform = 'translateX(-' + current * (cardW + gap) + 'px)';
    if (prevBtn) prevBtn.disabled = current === 0;
    if (nextBtn) nextBtn.disabled = current >= max;
    dotsWrap && dotsWrap.querySelectorAll('.fac-dot').forEach(function (d, i) {
      d.classList.toggle('active', i === current);
    });
  }

  if (prevBtn) prevBtn.addEventListener('click', function () { goTo(current - 1); });
  if (nextBtn) nextBtn.addEventListener('click', function () { goTo(current + 1); });

  var touchStartX = 0;
  track.addEventListener('touchstart', function (e) { touchStartX = e.touches[0].clientX; }, { passive: true });
  track.addEventListener('touchend', function (e) {
    var diff = touchStartX - e.changedTouches[0].clientX;
    if (Math.abs(diff) > 40) goTo(current + (diff > 0 ? 1 : -1));
  }, { passive: true });

  window.addEventListener('resize', function () { buildDots(); goTo(current); });
  buildDots();
  goTo(0);
})();

/* ── YouTube ID extractor (shared by all program pages) ──────── */
function _ytId(raw) {
  if (!raw) return '';
  try {
    var u = new URL(raw);
    if (u.hostname === 'youtu.be') return u.pathname.slice(1).split('?')[0];
    if (u.pathname.includes('/embed/')) return u.pathname.split('/embed/')[1].split('?')[0];
    return u.searchParams.get('v') || raw;
  } catch(e) { return raw; }
}

/* ── Narrative tab toggle ─────────────────────────────────────── */
function switchNarrTab(tab, btn) {
  document.querySelectorAll('.narr-tab').forEach(function (t) { t.classList.remove('active'); });
  document.querySelectorAll('.narr-tab-panel').forEach(function (p) { p.style.display = 'none'; });
  btn.classList.add('active');
  var panel = document.getElementById('narr-tab-' + tab);
  if (panel) panel.style.display = 'block';
}

/* ── Narrative video modal ────────────────────────────────────── */
function openNarrVideo(ytId, title) {
  var overlay = document.getElementById('yt-modal-overlay');
  var titleEl = document.getElementById('yt-modal-title');
  var body    = document.getElementById('yt-modal-body');
  if (!overlay) return;
  /* Accept full YouTube URLs as well as bare IDs */
  try {
    var u = new URL(ytId);
    ytId = u.searchParams.get('v') || u.pathname.split('/').pop();
  } catch (e) { /* ytId is already a bare ID */ }
  if (titleEl) titleEl.textContent = title || 'Video';
  if (body) {
    body.innerHTML =
      '<iframe src="https://www.youtube.com/embed/' + ytId +
      '?autoplay=1&rel=0&modestbranding=1" ' +
      'allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>';
  }
  overlay.classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeNarrVideo() {
  var overlay = document.getElementById('yt-modal-overlay');
  var body    = document.getElementById('yt-modal-body');
  if (overlay) overlay.classList.remove('open');
  if (body) setTimeout(function () { body.innerHTML = ''; }, 280);
  document.body.style.overflow = '';
}

(function () {
  document.addEventListener('DOMContentLoaded', function () {
    var ov = document.getElementById('yt-modal-overlay');
    if (ov) ov.addEventListener('click', function (e) { if (e.target === ov) closeNarrVideo(); });
  });
}());
