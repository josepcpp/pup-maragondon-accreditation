  <!-- YOUTUBE VIDEO MODAL -->
  <div id="yt-modal-overlay" role="dialog" aria-modal="true" aria-label="Video Player">
    <div class="yt-modal">
      <div class="yt-modal-header">
        <span id="yt-modal-title">Video</span>
        <button class="yt-modal-close" onclick="closeNarrVideo()" aria-label="Close">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="yt-modal-body" id="yt-modal-body"></div>
    </div>
  </div>

  <!-- PDF MODAL OVERLAY (shared viewer — used on exhibit.php and all compliance pages) -->
  <div id="pdf-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="pdf-modal">
      <div class="pdf-modal-header">
        <h4 id="modal-title">
          <i class="fa-solid fa-file-pdf" style="margin-right: 8px; color: var(--gold)"></i>
          <span id="modal-doc-name">Document</span>
        </h4>
        <button class="pdf-modal-close" onclick="closePDF()" aria-label="Close">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="pdf-modal-content">
        <div class="pdf-modal-sidebar" id="pdf-modal-sidebar"></div>
        <div class="pdf-modal-body" id="modal-body">
          <!-- PDF iframe injected by openPDF() in main.js -->
        </div>
      </div>
    </div>
  </div>
