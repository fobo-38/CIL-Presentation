  let fileIds = [];           // raw file IDs from the CSV
  let blobUrls = [];          // cached blob: URLs after fetching
  let currentIndex = 0;
  let isPlaying = true;
  let slideDuration = 5000;
  let refreshInterval = 30000;
  let slideTimer = null;
  let refreshTimer = null;
  let sheetCsvUrl = '';
  let imageColumn = 3;

  const configScreen = document.getElementById('config-screen');
  const imgEl = document.getElementById('current-image');
  const loadingText = document.getElementById('loading-text');
  const slideCounter = document.getElementById('slide-counter');
  const refreshStatus = document.getElementById('refresh-status');
  const playPauseBtn = document.getElementById('play-pause-btn');
  const errorMsg = document.getElementById('error-msg');

  // --- CSV parser ---
  function parseCsv(text) {
    const rows = [];
    text.split('\n').forEach(line => {
      const row = [];
      let cur = '', inQ = false;
      for (let i = 0; i < line.length; i++) {
        if (line[i] === '"') inQ = !inQ;
        else if (line[i] === ',' && !inQ) { row.push(cur.trim()); cur = ''; }
        else cur += line[i];
      }
      row.push(cur.trim());
      rows.push(row);
    });
    return rows;
  }

  // --- Extract file ID from any Drive URL format ---
  function extractFileId(url) {
    const m = url.match(/open\?id=([a-zA-Z0-9_-]+)/) ||
              url.match(/\/d\/([a-zA-Z0-9_-]+)/) ||
              url.match(/id=([a-zA-Z0-9_-]+)/);
    return m ? m[1] : null;
  }

  // --- Fetch a single Drive file as a blob URL using credentials ---
  async function fetchImageAsBlob(fileId) {
    // If already cached, return it
    if (blobUrls[fileId]) return blobUrls[fileId];

    try {
      const res = await fetch(`https://drive.google.com/uc?id=${fileId}&export=download`, {
        credentials: 'include' // This sends your Google login cookies along
      });

      if (!res.ok) {
        console.error(`Failed to fetch file ${fileId}: ${res.status}`);
        return null;
      }

      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      blobUrls[fileId] = url; // cache it
      return url;
    } catch (err) {
      console.error(`Error fetching file ${fileId}:`, err);
      return null;
    }
  }

  // --- Fetch CSV, extract file IDs ---
  async function fetchFileIds() {
    try {
      refreshStatus.textContent = 'refreshing...';
      const res = await fetch(sheetCsvUrl);
      if (!res.ok) throw new Error('Bad response');
      const text = await res.text();
      const rows = parseCsv(text);

      const ids = [];
      for (let i = 1; i < rows.length; i++) {
        const val = rows[i][imageColumn];
        if (val && val.startsWith('http')) {
          const id = extractFileId(val);
          if (id) ids.push(id);
        }
      }

      fileIds = ids;
      refreshStatus.textContent = `refreshed: ${new Date().toLocaleTimeString()} (${fileIds.length} images)`;

      // Preload any new images in background
      ids.forEach(id => { if (!blobUrls[id]) fetchImageAsBlob(id); });

      return ids.length > 0;
    } catch (err) {
      refreshStatus.textContent = 'refresh failed';
      console.error(err);
      return false;
    }
  }

  // --- Show current image ---
  async function showCurrentImage() {
    if (fileIds.length === 0) return;
    const id = fileIds[currentIndex];
    slideCounter.textContent = `${currentIndex + 1} / ${fileIds.length}`;

    const url = await fetchImageAsBlob(id);
    if (url) {
      imgEl.style.opacity = 0;
      setTimeout(() => {
        imgEl.src = url;
        imgEl.style.display = 'block';
        loadingText.style.display = 'none';
        imgEl.style.opacity = 1;
      }, 250);
    } else {
      console.warn('Could not load image, skipping...');
      // skip to next after a moment
      setTimeout(() => {
        currentIndex = (currentIndex + 1) % fileIds.length;
        showCurrentImage();
      }, 1000);
    }
  }

  // --- Start ---
  document.getElementById('start-btn').addEventListener('click', async () => {
    const url = document.getElementById('sheet-url-input').value.trim();
    imageColumn = parseInt(document.getElementById('img-col-input').value, 10) - 1;
    slideDuration = (parseInt(document.getElementById('duration-input').value, 10) || 5) * 1000;
    refreshInterval = (parseInt(document.getElementById('refresh-input').value, 10) || 30) * 1000;

    document.getElementById('duration-live').value = slideDuration / 1000;
    document.getElementById('refresh-live').value = refreshInterval / 1000;

    if (!url) {
      errorMsg.textContent = 'Please paste your CSV URL.';
      errorMsg.style.display = 'block';
      return;
    }

    sheetCsvUrl = url;
    errorMsg.style.display = 'none';

    const success = await fetchFileIds();
    if (!success) {
      errorMsg.textContent = 'Could not fetch CSV. Check the URL.';
      errorMsg.style.display = 'block';
      return;
    }

    configScreen.style.display = 'none';
    showCurrentImage();
    if (isPlaying) startSlideTimer();
    startRefreshLoop();
  });

  // --- Timers ---
  function startSlideTimer() {
    clearInterval(slideTimer);
    slideTimer = setInterval(() => {
      if (fileIds.length === 0) return;
      currentIndex = (currentIndex + 1) % fileIds.length;
      showCurrentImage();
    }, slideDuration);
  }

  function startRefreshLoop() {
    clearInterval(refreshTimer);
    refreshTimer = setInterval(fetchFileIds, refreshInterval);
  }

  // --- Controls ---
  playPauseBtn.addEventListener('click', () => {
    isPlaying = !isPlaying;
    playPauseBtn.textContent = isPlaying ? '⏸ Pause' : '▶ Play';
    playPauseBtn.classList.toggle('active', !isPlaying);
    if (isPlaying) startSlideTimer(); else clearInterval(slideTimer);
  });

  document.getElementById('prev-btn').addEventListener('click', () => {
    if (fileIds.length === 0) return;
    currentIndex = (currentIndex - 1 + fileIds.length) % fileIds.length;
    showCurrentImage();
    if (isPlaying) startSlideTimer();
  });

  document.getElementById('next-btn').addEventListener('click', () => {
    if (fileIds.length === 0) return;
    currentIndex = (currentIndex + 1) % fileIds.length;
    showCurrentImage();
    if (isPlaying) startSlideTimer();
  });

  document.getElementById('duration-live').addEventListener('change', function() {
    slideDuration = (parseInt(this.value, 10) || 5) * 1000;
    if (isPlaying) startSlideTimer();
  });

  document.getElementById('refresh-live').addEventListener('change', function() {
    refreshInterval = (parseInt(this.value, 10) || 30) * 1000;
    startRefreshLoop();
  });