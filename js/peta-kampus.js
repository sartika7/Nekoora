(() => {
  const mapRoot = document.querySelector('[data-campus-map]');
  if (!mapRoot) {
    return;
  }

  const buildings = Array.from(mapRoot.querySelectorAll('[data-campus-area]'));
  const mapLayout = mapRoot.querySelector('[data-campus-map-layout]');
  const reportPanel = mapRoot.querySelector('[data-campus-report-panel]');
  const reportContent = mapRoot.querySelector('[data-campus-report-content]');
  const closeButton = mapRoot.querySelector('[data-campus-report-close]');
  let selectedBuilding = null;
  let requestSequence = 0;
  let activeReports = [];
  let activeFilter = 'Semua';
  let searchInput = null;
  let filterButtons = [];
  let resultsCount = null;
  let resultsList = null;

  const makeElement = (tagName, className, text) => {
    const element = document.createElement(tagName);
    if (className) {
      element.className = className;
    }
    if (text !== undefined) {
      element.textContent = text;
    }
    return element;
  };

  const formatDate = (dateValue) => {
    if (!dateValue) {
      return 'Tanggal tidak tersedia';
    }

    const date = new Date(`${dateValue}T00:00:00`);
    if (Number.isNaN(date.getTime())) {
      return dateValue;
    }

    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(date);
  };

  const createPanelHeader = (locationName, countText) => {
    const heading = makeElement('div', 'campus-map-report-heading');
    heading.append(makeElement('h2', '', `Laporan di ${locationName}`));
    heading.append(makeElement('p', 'campus-map-report-count', countText));
    return heading;
  };

  const createPhotoFallback = () => {
    const fallback = makeElement('div', 'campus-map-photo-fallback');
    fallback.setAttribute('role', 'img');
    fallback.setAttribute('aria-label', 'Foto barang tidak tersedia');
    fallback.append(makeElement('span', '', 'Foto tidak tersedia'));
    return fallback;
  };

  const createReportCard = (report) => {
    const card = makeElement('a', 'campus-map-report-card');
    card.href = `detail_publik.php?id=${encodeURIComponent(report.id)}`;

    const photoFrame = makeElement('div', 'campus-map-report-photo');
    if (report.foto_tersedia === true) {
      const image = document.createElement('img');
      image.src = `detail_publik.php?id=${encodeURIComponent(report.id)}&foto=1`;
      image.alt = `Foto barang: ${report.nama_barang}`;
      image.loading = 'lazy';
      image.addEventListener(
        'error',
        () => photoFrame.replaceChildren(createPhotoFallback()),
        { once: true }
      );
      photoFrame.append(image);
    } else {
      photoFrame.append(createPhotoFallback());
    }
    card.append(photoFrame);

    const copy = makeElement('div', 'campus-map-report-copy');
    const titleRow = makeElement('div', 'campus-map-report-title-row');
    titleRow.append(makeElement('h3', 'campus-map-report-title', report.nama_barang));
    const typeClass = report.jenis_laporan === 'Temuan' ? 'is-found' : 'is-lost';
    titleRow.append(
      makeElement('span', `campus-map-report-type ${typeClass}`, report.jenis_laporan)
    );
    copy.append(titleRow);
    copy.append(makeElement('p', 'campus-map-report-meta', `Kategori: ${report.kategori}`));
    copy.append(
      makeElement('p', 'campus-map-report-meta', `Tanggal kejadian: ${formatDate(report.tanggal_kejadian)}`)
    );
    copy.append(makeElement('p', 'campus-map-report-meta', `Lokasi kampus: ${report.lokasi_kampus}`));
    if (report.detail_lokasi) {
      copy.append(makeElement('p', 'campus-map-report-meta', `Detail lokasi: ${report.detail_lokasi}`));
    }
    card.append(copy);
    return card;
  };

  const renderFilteredReports = () => {
    const searchTerm = searchInput.value.trim().toLocaleLowerCase('id-ID');
    const visibleReports = activeReports.filter((report) => {
      const itemName = String(report.nama_barang ?? '').toLocaleLowerCase('id-ID');
      const matchesName = itemName.includes(searchTerm);
      const matchesType = activeFilter === 'Semua' || report.jenis_laporan === activeFilter;
      return matchesName && matchesType;
    });

    resultsCount.textContent = `${visibleReports.length} dari ${activeReports.length} laporan aktif`;
    if (activeReports.length === 0) {
      resultsList.replaceChildren(
        makeElement('p', 'campus-map-empty', 'Belum ada laporan aktif di lokasi ini.')
      );
      return;
    }
    if (visibleReports.length === 0) {
      resultsList.replaceChildren(
        makeElement('p', 'campus-map-empty', 'Tidak ada laporan yang sesuai dengan pencarian atau filter.')
      );
      return;
    }

    resultsList.replaceChildren(...visibleReports.map(createReportCard));
  };

  const renderReports = (locationName, reports) => {
    activeReports = reports;
    activeFilter = 'Semua';

    const searchLabel = makeElement('label', 'campus-map-report-search-label');
    searchLabel.htmlFor = 'campus-map-report-search';
    searchLabel.append(makeElement('span', '', 'Cari nama barang'));
    searchInput = document.createElement('input');
    searchInput.id = 'campus-map-report-search';
    searchInput.className = 'campus-map-report-search';
    searchInput.type = 'search';
    searchInput.placeholder = 'Cari nama barang';
    searchInput.autocomplete = 'off';
    searchLabel.append(searchInput);

    const controls = makeElement('div', 'campus-map-report-controls');
    controls.append(searchLabel);
    const filterGroup = makeElement('div', 'campus-map-report-filters');
    filterGroup.setAttribute('role', 'group');
    filterGroup.setAttribute('aria-label', 'Filter jenis laporan');
    filterButtons = [];
    ['Semua', 'Kehilangan', 'Temuan'].forEach((filterName) => {
      const button = makeElement('button', 'campus-map-report-filter', filterName);
      button.type = 'button';
      button.setAttribute('aria-pressed', filterName === activeFilter ? 'true' : 'false');
      button.addEventListener('click', () => {
        activeFilter = filterName;
        filterButtons.forEach((filterButton) => {
          filterButton.setAttribute(
            'aria-pressed',
            filterButton.textContent === activeFilter ? 'true' : 'false'
          );
        });
        renderFilteredReports();
      });
      filterButtons.push(button);
      filterGroup.append(button);
    });
    controls.append(filterGroup);

    resultsCount = makeElement('p', 'campus-map-report-count');
    resultsList = makeElement('div', 'campus-map-report-list');
    reportContent.replaceChildren(
      createPanelHeader(locationName, `${reports.length} laporan aktif`),
      controls,
      resultsCount,
      resultsList
    );
    searchInput.addEventListener('input', renderFilteredReports);
    renderFilteredReports();
  };

  const showError = (locationName, message) => {
    reportContent.replaceChildren(
      createPanelHeader(locationName, 'Laporan belum dapat dimuat'),
      makeElement('p', 'campus-map-error', message)
    );
  };

  const clearReportState = () => {
    activeReports = [];
    activeFilter = 'Semua';
    searchInput = null;
    filterButtons = [];
    resultsCount = null;
    resultsList = null;
  };

  const closePanel = (restoreFocus = true) => {
    requestSequence += 1;
    reportPanel.hidden = true;
    reportPanel.setAttribute('aria-busy', 'false');
    mapLayout.classList.remove('has-selected-area');
    reportContent.replaceChildren();
    clearReportState();
    buildings.forEach((building) => {
      building.classList.remove('is-selected');
      building.setAttribute('aria-expanded', 'false');
    });

    const previousSelection = selectedBuilding;
    selectedBuilding = null;
    if (restoreFocus && previousSelection) {
      previousSelection.focus();
    }
  };

  const openPanel = async (building) => {
    const locationId = building.dataset.locationId;
    const locationName = building.dataset.locationName;
    const currentRequest = ++requestSequence;
    selectedBuilding = building;
    clearReportState();

    buildings.forEach((item) => {
      const selected = item === building;
      item.classList.toggle('is-selected', selected);
      item.setAttribute('aria-expanded', selected ? 'true' : 'false');
    });

    mapLayout.classList.add('has-selected-area');
    reportPanel.hidden = false;
    reportPanel.setAttribute('aria-busy', 'true');
    reportContent.replaceChildren(createPanelHeader(locationName, 'Memuat laporan...'));

    try {
      const requestUrl = new URL('beranda.php', window.location.href);
      requestUrl.searchParams.set('ajax', 'laporan_lokasi');
      requestUrl.searchParams.set('lokasi_id', locationId);

      const response = await fetch(requestUrl, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const data = await response.json();
      if (currentRequest !== requestSequence) {
        return;
      }
      if (!response.ok) {
        throw new Error(data.error || 'Laporan lokasi belum dapat dimuat.');
      }
      if (!Array.isArray(data.laporan) || typeof data.lokasi !== 'string') {
        throw new Error('Format data laporan lokasi tidak sesuai.');
      }

      renderReports(data.lokasi, data.laporan);
    } catch (error) {
      if (currentRequest !== requestSequence) {
        return;
      }
      showError(
        locationName,
        error instanceof Error ? error.message : 'Laporan lokasi belum dapat dimuat.'
      );
    } finally {
      if (currentRequest === requestSequence) {
        reportPanel.setAttribute('aria-busy', 'false');
        reportPanel.scrollIntoView({ block: 'nearest' });
      }
    }
  };

  buildings.forEach((building) => {
    building.addEventListener('click', () => {
      openPanel(building);
    });
    building.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        openPanel(building);
      }
    });
  });

  closeButton.addEventListener('click', () => closePanel());
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !reportPanel.hidden) {
      closePanel();
    }
  });
})();
