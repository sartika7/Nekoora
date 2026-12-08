<?php
$campusMapGeometry = [
    'Fakultas Teknik' => [
        'x' => 40,
        'y' => 250,
        'width' => 330,
        'height' => 190,
        'label' => ['FAKULTAS', 'TEKNIK'],
        'style' => 'teknik',
    ],
    'Fakultas Matematika dan Ilmu Pengetahuan Alam (FMIPA)' => [
        'x' => 168,
        'y' => 109,
        'width' => 300,
        'height' => 178,
        'label' => ['FAKULTAS MATEMATIKA', 'DAN ILMU PENGETAHUAN', 'ALAM'],
        'style' => 'fmipa',
    ],
    'Fakultas Pertanian' => [
        'x' => 800,
        'y' => 138,
        'width' => 300,
        'height' => 174,
        'label' => ['FAKULTAS', 'PERTANIAN'],
        'style' => 'pertanian',
    ],
    'Fakultas Sastra dan Budaya' => [
        'x' => 900,
        'y' => 288,
        'width' => 290,
        'height' => 178,
        'label' => ['FAKULTAS SASTRA', '& BUDAYA'],
        'style' => 'sastra',
    ],
    'Perpustakaan Kampus 4' => [
        'x' => 451,
        'y' => 318,
        'width' => 340,
        'height' => 170,
        'label' => ['PERPUSTAKAAN', 'KAMPUS 4'],
        'style' => 'perpustakaan',
    ],
    'Gerbang Kampus 4' => [
        'x' => 530,
        'y' => 555,
        'width' => 390,
        'height' => 170,
        'label' => ['GERBANG', 'KAMPUS 4'],
        'style' => 'gerbang',
    ],
];

$campusMapStatement = $koneksi->prepare(
    "SELECT id, nama_lokasi
     FROM lokasi_kampus
     WHERE status = 'Aktif'"
);
if (!$campusMapStatement) {
    error_log('Peta Kampus - Menyiapkan lokasi gedung: ' . $koneksi->error);
    http_response_code(500);
    exit('Lokasi peta tidak dapat dimuat saat ini.');
}
if (
    !$campusMapStatement->execute()
    || !$campusMapStatement->bind_result($campusMapLocationId, $campusMapLocationName)
) {
    $campusMapError = $campusMapStatement->error;
    $campusMapStatement->close();
    error_log('Peta Kampus - Memuat lokasi gedung: ' . $campusMapError);
    http_response_code(500);
    exit('Lokasi peta tidak dapat dimuat saat ini.');
}

$campusMapLocationIds = [];
$campusMapFetchResult = null;
while (($campusMapFetchResult = $campusMapStatement->fetch()) === true) {
    $campusMapLocationIds[(string) $campusMapLocationName] = (int) $campusMapLocationId;
}
if ($campusMapFetchResult === false) {
    $campusMapError = $campusMapStatement->error;
    $campusMapStatement->close();
    error_log('Peta Kampus - Membaca lokasi gedung: ' . $campusMapError);
    http_response_code(500);
    exit('Lokasi peta tidak dapat dimuat saat ini.');
}
$campusMapStatement->close();

$campusMapMissingLocations = array_diff(
    array_keys($campusMapGeometry),
    array_keys($campusMapLocationIds)
);
if ($campusMapMissingLocations !== []) {
    error_log('Peta Kampus - Lokasi gedung aktif tidak ditemukan: ' . implode(', ', $campusMapMissingLocations));
    http_response_code(500);
    exit('Lokasi peta tidak dapat dimuat saat ini.');
}

$campusMapEscape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>

<section class="campus-map-section" id="peta-kampus" data-campus-map aria-label="Denah Kampus 4 UNG">
  <div class="campus-map-layout" data-campus-map-layout>
    <div class="campus-map-canvas">
    <svg
      class="campus-map-svg"
      viewBox="0 0 1200 800"
      role="group"
      aria-labelledby="campus-plan-title campus-plan-description"
    >
      <title id="campus-plan-title">Denah Kampus 4 Universitas Negeri Gorontalo</title>
      <desc id="campus-plan-description">Ilustrasi jalan kampus dan enam gedung: Fakultas Matematika dan Ilmu Pengetahuan Alam, Fakultas Teknik, Fakultas Pertanian, Fakultas Sastra dan Budaya, Perpustakaan Kampus 4, dan Gerbang Kampus 4.</desc>
      <defs>
        <linearGradient id="campus-ground-gradient" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stop-color="#F7FAF6"></stop>
          <stop offset="1" stop-color="#EAF1F2"></stop>
        </linearGradient>
        <linearGradient id="campus-lawn-gradient" x1="0" y1="0" x2="0.9" y2="1">
          <stop offset="0" stop-color="#D9EAD8"></stop>
          <stop offset="1" stop-color="#BED8C0"></stop>
        </linearGradient>
        <linearGradient id="campus-glass-gradient" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stop-color="#DDF2FA"></stop>
          <stop offset="1" stop-color="#8DB8D4"></stop>
        </linearGradient>
        <g id="campus-tree-round">
          <ellipse class="campus-tree-shadow" cx="0" cy="-1" rx="26" ry="7"></ellipse>
          <path class="campus-tree-trunk" d="M-3 0 L-2 -31 L3 -31 L5 0 Z"></path>
          <path class="campus-tree-canopy-base" d="M-1 -75 C-13 -77 -22 -69 -21 -58 C-32 -54 -34 -42 -26 -35 C-23 -27 -12 -25 -4 -29 C4 -24 17 -27 20 -36 C31 -43 27 -56 19 -60 C20 -71 8 -78 -1 -75 Z"></path>
          <path class="campus-tree-canopy-mid" d="M-15 -57 C-13 -67 -3 -70 4 -65 C12 -68 20 -61 18 -53 C27 -48 24 -38 16 -35 C8 -29 -3 -32 -6 -37 C-16 -34 -24 -42 -20 -50 Z"></path>
          <path class="campus-tree-highlight" d="M-14 -59 C-11 -67 -2 -68 3 -63 C0 -57 -5 -54 -12 -54 Z M7 -62 C14 -64 19 -58 17 -52 C12 -52 9 -55 7 -62 Z M-3 -43 C2 -50 12 -49 15 -43 C12 -36 2 -35 -3 -43 Z"></path>
          <path class="campus-tree-vein" d="M-14 -57 l7 5 m13 -11 1 8 m-7 12 8 4"></path>
        </g>
        <g id="campus-tree-pine">
          <ellipse class="campus-tree-shadow" cx="0" cy="-1" rx="21" ry="6"></ellipse>
          <path class="campus-tree-trunk" d="M-2 0 L-1 -38 L3 -38 L4 0 Z"></path>
          <path class="campus-pine-layer campus-pine-layer-back" d="M1 -84 L-22 -48 L-11 -49 L-27 -27 L-12 -31 L-19 -14 L20 -14 L13 -31 L27 -27 L12 -49 L23 -48 Z"></path>
          <path class="campus-pine-layer" d="M0 -80 L-17 -51 L-8 -52 L-22 -33 L-9 -36 L-14 -20 L15 -20 L10 -36 L22 -33 L8 -52 L17 -51 Z"></path>
          <path class="campus-pine-highlight" d="M0 -72 L-10 -52 L-5 -53 L-14 -38 L-5 -40 L-8 -29 L-1 -29 Z"></path>
        </g>
        <g id="campus-shrub">
          <ellipse class="campus-shrub-shadow" cx="0" cy="0" rx="24" ry="6"></ellipse>
          <path class="campus-shrub-base" d="M-23 -2 C-28 -10 -21 -18 -14 -16 C-10 -27 1 -27 5 -19 C14 -26 23 -19 20 -11 C28 -6 22 1 15 1 Z"></path>
          <path class="campus-shrub-highlight" d="M-17 -10 C-14 -17 -7 -17 -4 -12 C-7 -7 -13 -6 -17 -10 Z M1 -15 C6 -22 14 -18 13 -12 C8 -9 3 -10 1 -15 Z M10 -6 C15 -12 21 -9 19 -4 C15 -2 12 -3 10 -6 Z"></path>
        </g>
      </defs>
      <rect class="campus-ground" x="0" y="0" width="1200" height="800" fill="url(#campus-ground-gradient)"></rect>
      <path class="campus-island-shadow" d="M44 210 Q75 82 245 48 L920 48 Q1093 77 1150 236 L1150 584 Q1102 749 935 783 L238 783 Q83 746 44 589 Z"></path>
      <path class="campus-island" d="M40 198 Q75 76 244 42 L922 42 Q1095 70 1190 228 L1190 582 Q1110 756 934 790 L235 790 Q76 752 40 582 Z"></path>
      <g class="campus-landscape-base" aria-hidden="true" pointer-events="none">
        <path class="campus-lawn campus-lawn-north" d="M112 170 C188 82 313 76 418 102 C490 120 520 163 586 155 C678 143 748 72 871 83 C1004 92 1090 172 1094 259 C1097 328 1039 350 989 348 C934 346 883 316 831 327 C757 343 751 390 691 397 C613 407 566 357 491 354 C399 350 353 395 270 376 C167 353 79 271 112 170 Z"></path>
        <path class="campus-lawn campus-lawn-south" d="M103 572 C172 510 262 516 343 545 C409 569 453 615 535 619 C634 622 693 564 777 548 C884 528 1014 557 1080 626 C1054 693 975 725 879 728 L246 728 C171 712 121 660 103 572 Z"></path>
        <path class="campus-garden-bed" d="M454 170 C477 146 523 143 547 160 C569 176 560 199 538 210 C513 222 474 211 456 194 Z"></path>
        <path class="campus-garden-bed campus-garden-bed-east" d="M966 590 C995 569 1038 575 1056 599 C1071 619 1054 642 1024 645 C994 648 963 629 960 610 Z"></path>
      </g>
      <g class="campus-roads" aria-hidden="true">
        <path class="campus-road-edge campus-road-marked" d="M548 62 C540 104 543 157 560 205"></path>
        <path class="campus-road campus-road-marked" d="M548 62 C540 104 543 157 560 205"></path>
        <path class="campus-road-edge campus-road-marked" d="M560 205 C507 231 468 270 445 316 C422 360 418 405 433 445 C447 480 473 498 505 505"></path>
        <path class="campus-road campus-road-marked" d="M560 205 C507 231 468 270 445 316 C422 360 418 405 433 445 C447 480 473 498 505 505"></path>
        <path class="campus-road-edge campus-road-marked" d="M560 205 C630 214 703 241 752 281 C799 320 822 366 820 409 C818 450 806 481 790 505"></path>
        <path class="campus-road campus-road-marked" d="M560 205 C630 214 703 241 752 281 C799 320 822 366 820 409 C818 450 806 481 790 505"></path>
        <path class="campus-road-edge campus-road-marked" d="M62 485 C145 474 235 486 325 505 C393 520 455 519 505 505"></path>
        <path class="campus-road campus-road-marked" d="M62 485 C145 474 235 486 325 505 C393 520 455 519 505 505"></path>
        <path class="campus-road-edge campus-road-marked" d="M1136 495 C1065 500 1005 524 925 538 C871 547 826 525 790 505"></path>
        <path class="campus-road campus-road-marked" d="M1136 495 C1065 500 1005 524 925 538 C871 547 826 525 790 505"></path>
        <path class="campus-road-edge campus-road-marked" d="M505 505 C552 532 600 542 650 542 C681 542 704 539 725 535 C751 530 775 520 790 505"></path>
        <path class="campus-road campus-road-marked" d="M505 505 C552 532 600 542 650 542 C681 542 704 539 725 535 C751 530 775 520 790 505"></path>
        <path class="campus-road-edge campus-road-marked" d="M725 780 C724 700 724 610 725 535"></path>
        <path class="campus-road campus-road-marked" d="M725 780 C724 700 724 610 725 535"></path>
        <path class="campus-road-dashes" d="M548 62 C540 104 543 157 560 205 M560 205 C507 231 468 270 445 316 C422 360 418 405 433 445 C447 480 473 498 505 505 M560 205 C630 214 703 241 752 281 C799 320 822 366 820 409 C818 450 806 481 790 505 M62 485 C145 474 235 486 325 505 C393 520 455 519 505 505 M1136 495 C1065 500 1005 524 925 538 C871 547 826 525 790 505 M505 505 C552 532 600 542 650 542 C681 542 704 539 725 535 C751 530 775 520 790 505 M725 780 C724 700 724 610 725 535"></path>
      </g>
      <g class="campus-landscape-details" aria-hidden="true" pointer-events="none">
        <g transform="translate(200 -50)">
          <path class="campus-flowerbed-edge" d="M441 178 C462 157 499 156 517 172 C528 183 520 198 501 203 C477 209 450 198 441 178 Z"></path>
          <path class="campus-flowerbed-soil" d="M449 178 C466 164 494 164 508 175 C514 181 507 192 493 196 C475 201 457 192 449 178 Z"></path>
          <path class="campus-flower-stem" d="M463 190 l2 -17 m12 20 1 -23 m13 21 3 -19 m11 13 1 -16"></path>
          <path class="campus-flower-head" d="M465 174 q-6 -5 0 -8 q6 2 3 7 q6 -4 8 2 q-2 5 -8 4 q2 6 -4 7 q-5 -3 -2 -8 q-6 1 -7 -5 q4 -4 10 1 Z M492 171 q-5 -5 1 -8 q5 2 2 7 q6 -3 8 2 q-2 5 -8 4 q2 6 -3 7 q-5 -3 -2 -8 q-6 1 -7 -5 q4 -4 9 1 Z"></path>
        </g>
        <use href="#campus-tree-round" transform="translate(91 248) scale(.72)"></use>
        <use href="#campus-tree-pine" transform="translate(80 580) scale(.72)"></use>
        <use href="#campus-tree-round" transform="translate(147 626) scale(.78)"></use>
        <use href="#campus-tree-pine" transform="translate(370 160) scale(.62)"></use>
        <use href="#campus-tree-round" transform="translate(457 112) scale(.57)"></use>
        <use href="#campus-tree-pine" transform="translate(696 118) scale(.65)"></use>
        <use href="#campus-tree-round" transform="translate(1091 235) scale(.77)"></use>
        <use href="#campus-tree-pine" transform="translate(1100 600) scale(.75)"></use>
        <use href="#campus-tree-round" transform="translate(1037 644) scale(.76)"></use>
        <use href="#campus-tree-pine" transform="translate(960 720) scale(.69)"></use>
        <use href="#campus-tree-round" transform="translate(411 702) scale(.68)"></use>
        <use href="#campus-tree-pine" transform="translate(254 700) scale(.65)"></use>
        <use href="#campus-shrub" transform="translate(393 285) scale(.7)"></use>
        <use href="#campus-shrub" transform="translate(785 250) scale(.72)"></use>
        <use href="#campus-shrub" transform="translate(921 578) scale(.8)"></use>
        <use href="#campus-shrub" transform="translate(444 640) scale(.75)"></use>
      </g>

      <?php foreach ($campusMapGeometry as $locationName => $geometry): ?>
        <?php
          $x = (int) $geometry['x'];
          $y = (int) $geometry['y'];
          $width = (int) $geometry['width'];
          $height = (int) $geometry['height'];
        ?>
        <g
          class="campus-building"
          data-campus-area=""
          data-location-id="<?= $campusMapLocationIds[$locationName] ?>"
          data-location-name="<?= $campusMapEscape($locationName) ?>"
          role="button"
          tabindex="0"
          aria-controls="campus-map-report-panel"
          aria-expanded="false"
          aria-label="Lihat laporan di <?= $campusMapEscape($locationName) ?>"
        >
          <title><?= $campusMapEscape($locationName) ?></title>
          <?php if ($geometry['style'] === 'teknik'): ?>
            <path class="campus-building-hit-area" d="M52 311 L102 282 L360 290 L360 386 L308 415 L52 407 Z" aria-hidden="true"></path>
            <ellipse class="campus-building-hit-shadow" cx="205" cy="423" rx="156" ry="17" aria-hidden="true"></ellipse>
          <?php elseif ($geometry['style'] === 'fmipa'): ?>
            <path class="campus-building-hit-area" d="M184 154 L230 131 L454 138 L454 230 L408 254 L184 246 Z" aria-hidden="true"></path>
            <ellipse class="campus-building-hit-shadow" cx="318" cy="266" rx="142" ry="16" aria-hidden="true"></ellipse>
          <?php elseif ($geometry['style'] === 'pertanian'): ?>
            <path class="campus-building-hit-area" d="M808 199 L856 163 L1082 171 L1086 185 L1086 268 L1038 292 L814 284 Z" aria-hidden="true"></path>
            <ellipse class="campus-building-hit-shadow" cx="950" cy="302" rx="143" ry="16" aria-hidden="true"></ellipse>
          <?php elseif ($geometry['style'] === 'sastra'): ?>
            <path class="campus-building-hit-area" d="M910 346 L955 319 L1180 328 L1180 414 L1130 440 L914 431 Z" aria-hidden="true"></path>
            <ellipse class="campus-building-hit-shadow" cx="1045" cy="449" rx="138" ry="16" aria-hidden="true"></ellipse>
          <?php elseif ($geometry['style'] === 'perpustakaan'): ?>
            <path class="campus-building-hit-area" d="M467 360 L512 336 L776 342 L776 434 L727 459 L467 449 Z" aria-hidden="true"></path>
            <ellipse class="campus-building-hit-shadow" cx="603" cy="463" rx="163" ry="16" aria-hidden="true"></ellipse>
          <?php elseif ($geometry['style'] === 'gerbang'): ?>
            <path class="campus-building-hit-area" d="M530 627 H608 V691 H530 Z M842 627 H920 V691 H842 Z M697 580 H710 V685 H697 Z M730 580 H743 V685 H730 Z" aria-hidden="true"></path>
            <path class="campus-building-hit-area campus-building-hit-area--arch" d="M621 632 Q725 550 829 632" aria-hidden="true"></path>
            <ellipse class="campus-building-hit-shadow" cx="725" cy="681" rx="189" ry="17" aria-hidden="true"></ellipse>
          <?php endif; ?>
          <g class="campus-building-visual">

          <?php if ($geometry['style'] === 'gerbang'): ?>
            <?php
              $gateCenter = $x + ($width / 2);
              $gateScaleX = $width / 360;
            ?>
            <g class="campus-gate-art" transform="translate(<?= $x ?> <?= $y ?>) scale(<?= $gateScaleX ?> .88)">
              <path class="campus-gate-roadway" d="M88 110 H272 V154 H88 Z"></path>
              <path class="campus-gate-portal-side" d="M72 79 L91 68 V142 L72 154 Z M288 79 L269 68 V142 L288 154 Z"></path>
              <path class="campus-gate-portal-front" d="M0 82 H72 V154 H0 Z M288 82 H360 V154 H288 Z"></path>
              <path class="campus-gate-portal-cap" d="M0 82 L18 70 H91 L72 82 Z M288 82 L269 70 H342 L360 82 Z"></path>
              <path class="campus-gate-arch-shadow" d="M84 91 Q180 -2 276 91"></path>
              <path class="campus-gate-arch" d="M84 88 Q180 -5 276 88"></path>
              <path class="campus-gate-lattice" d="M91 82 L120 98 M112 61 L143 91 M143 38 L164 84 M180 12 V79 M217 38 L196 84 M248 61 L217 91 M269 82 L240 98"></path>
              <path class="campus-gate-crossbeam" d="M82 94 Q180 111 278 94"></path>
              <path class="campus-gate-pillar-side" d="M164 31 L171 26 V139 L164 145 Z M194 31 L201 26 V139 L194 145 Z"></path>
              <path class="campus-gate-pillar-front" d="M155 35 L164 29 V143 L155 149 Z M185 35 L194 29 V143 L185 149 Z"></path>
              <path class="campus-gate-pillar-cap" d="M153 35 L165 26 L174 31 L162 40 Z M183 35 L195 26 L204 31 L192 40 Z"></path>
            </g>
            <text class="campus-building-label campus-building-label--gate" x="<?= $gateCenter ?>" y="<?= $y + 108 ?>">
              <tspan x="<?= $gateCenter ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $gateCenter ?>" dy="1em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
            </text>
          <?php elseif ($geometry['style'] === 'fmipa'): ?>
            <?php $labelX = $x + 150; ?>
            <g class="campus-building-art campus-building-art--fmipa" transform="translate(<?= $x ?> <?= $y ?>)">
              <path class="campus-building-side campus-building-side--fmipa" d="M240 62 L286 38 V121 L240 145 Z"></path>
              <path class="campus-building-front campus-building-front--fmipa" d="M16 54 L240 62 V145 L16 137 Z"></path>
              <path class="campus-building-roof campus-building-roof--fmipa" d="M16 45 L62 22 L286 29 L240 53 Z"></path>
              <path class="campus-roof-parapet-front campus-roof-parapet-front--fmipa" d="M16 45 L240 53 V62 L16 54 Z"></path>
              <path class="campus-roof-parapet-side campus-roof-parapet-side--fmipa" d="M240 53 L286 29 V38 L240 62 Z"></path>
              <path class="campus-building-plinth" d="M16 137 L240 145 L286 121"></path>
              <g class="campus-building-detail-layer" aria-hidden="true" pointer-events="none">
                <path class="campus-building-floor-lines" d="M18 88 L240 96 M18 113 L240 121 M240 96 L286 72 M240 121 L286 97"></path>
                <path class="campus-building-window campus-building-window--fmipa" d="M32 66 L45 67 V82 L32 81 Z M62 67 L75 68 V83 L62 82 Z M89 68 L102 69 V84 L89 83 Z M177 72 L190 73 V88 L177 87 Z M204 73 L217 74 V89 L204 88 Z M226 74 L237 74 V89 L226 89 Z M32 91 L45 92 V107 L32 106 Z M62 92 L75 93 V108 L62 107 Z M89 93 L102 94 V109 L89 108 Z M177 97 L190 98 V113 L177 112 Z M204 98 L217 99 V114 L204 113 Z M226 99 L237 99 V114 L226 114 Z M32 116 L45 117 V132 L32 131 Z M62 117 L75 118 V133 L62 132 Z M89 118 L102 119 V134 L89 133 Z M177 122 L190 123 V138 L177 137 Z M204 123 L217 124 V139 L204 138 Z M226 124 L237 124 V139 L226 139 Z"></path>
                <path class="campus-fmipa-center" d="M108 59 L160 61 V111 L108 109 Z"></path>
                <path class="campus-fmipa-lattice" d="M117 62 V108 M126 62 V108 M135 63 V109 M144 63 V109 M153 64 V110 M108 74 L160 76 M108 87 L160 89 M108 100 L160 102"></path>
                <path class="campus-building-door" d="M128 113 L153 114 V140 L128 139 Z"></path>
                <path class="campus-entrance-flat-canopy" d="M120 111 L159 112 V117 L120 116 Z"></path>
                <path class="campus-building-side-window" d="M253 61 L269 53 V72 L253 80 Z M253 88 L269 80 V99 L253 107 Z M253 115 L269 107 V116 L253 124 Z"></path>
              </g>
            </g>
            <text class="campus-building-label campus-building-label--fmipa" x="<?= $labelX ?>" y="<?= $y - 40 ?>" aria-label="FAKULTAS MATEMATIKA DAN ILMU PENGETAHUAN ALAM">
              <tspan x="<?= $labelX ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $labelX ?>" dy="1.15em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
              <tspan x="<?= $labelX ?>" dy="1.15em"><?= $campusMapEscape($geometry['label'][2]) ?></tspan>
            </text>
          <?php elseif ($geometry['style'] === 'teknik'): ?>
            <?php $labelX = $x + 165; ?>
            <g class="campus-building-art campus-building-art--teknik" transform="translate(<?= $x ?> <?= $y ?>)">
              <path class="campus-building-side campus-building-side--teknik" d="M268 69 L320 40 V136 L268 165 Z"></path>
              <path class="campus-building-front campus-building-front--teknik" d="M12 61 L268 69 V165 L12 157 Z"></path>
              <path class="campus-building-roof campus-building-roof--teknik campus-roof-hip-front" d="M12 61 L62 32 L184 36 L268 69 Z"></path>
              <path class="campus-building-roof campus-building-roof--teknik campus-roof-hip-side" d="M62 32 L320 40 L268 69 L184 36 Z"></path>
              <path class="campus-roof-eave-front campus-roof-eave-front--teknik" d="M12 61 L268 69 V78 L12 70 Z"></path>
              <path class="campus-roof-eave-side" d="M268 69 L320 40 V49 L268 78 Z"></path>
              <path class="campus-building-plinth" d="M12 157 L268 165 L320 136"></path>
              <g class="campus-building-detail-layer" aria-hidden="true" pointer-events="none">
                <path class="campus-building-floor-lines" d="M14 92 L268 100 M14 125 L268 133 M268 100 L320 71 M268 133 L320 104"></path>
                <path class="campus-building-window campus-building-window--teknik" d="M29 73 L44 74 V91 L29 90 Z M62 74 L77 75 V92 L62 91 Z M95 75 L110 76 V93 L95 92 Z M187 78 L202 78 V95 L187 95 Z M220 79 L235 80 V96 L220 96 Z M247 80 L260 80 V97 L247 97 Z M29 105 L44 106 V123 L29 122 Z M62 106 L77 107 V124 L62 123 Z M95 107 L110 108 V125 L95 124 Z M187 110 L202 111 V128 L187 127 Z M220 111 L235 112 V129 L220 128 Z M247 112 L260 112 V129 L247 129 Z M29 137 L44 138 V154 L29 153 Z M62 138 L77 139 V155 L62 154 Z M95 139 L110 140 V156 L95 155 Z M187 142 L202 143 V159 L187 158 Z M220 143 L235 144 V160 L220 159 Z M247 144 L260 144 V161 L247 161 Z"></path>
                <path class="campus-building-side-window" d="M281 77 L297 68 V88 L281 97 Z M281 107 L297 98 V118 L281 127 Z M281 134 L297 125 V144 L281 153 Z"></path>
                <path class="campus-facade-feature-panel campus-facade-feature-panel--teknik" d="M121 66 L174 68 V111 L121 109 Z"></path>
                <path class="campus-facade-feature-lines" d="M130 69 V108 M141 69 V109 M152 70 V109 M163 70 V110 M121 82 L174 84 M121 96 L174 98"></path>
                <path class="campus-building-door" d="M138 123 L164 124 V157 L138 156 Z"></path>
                <path class="campus-entrance-portico-side campus-entrance-portico-side--teknik" d="M128 113 L117 121 V155 L128 159 Z"></path>
                <path class="campus-entrance-portico-front campus-entrance-portico-front--teknik" d="M128 113 L175 115 V157 L128 155 Z"></path>
                <path class="campus-entrance-door campus-entrance-door--teknik" d="M139 126 L163 127 V155 L139 154 Z"></path>
                <path class="campus-entrance-portico-roof campus-entrance-portico-roof--teknik" d="M119 111 L166 113 L183 101 L137 99 Z"></path>
                <path class="campus-entrance-portico-eave campus-entrance-portico-eave--teknik" d="M119 111 L166 113 V119 L119 117 Z M166 113 L183 101 V107 L166 119 Z"></path>
                <path class="campus-entrance-column" d="M130 119 V153 M173 121 V155"></path>
                <path class="campus-entrance-sign-panel" d="M136 108 H164"></path>
              </g>
            </g>
            <text class="campus-building-label" x="<?= $labelX ?>" y="<?= $y + 177 ?>">
              <tspan x="<?= $labelX ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $labelX ?>" dy="1em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
            </text>
          <?php elseif ($geometry['style'] === 'pertanian'): ?>
            <?php $labelX = $x + 150; ?>
            <g class="campus-building-art campus-building-art--pertanian" transform="translate(<?= $x ?> <?= $y ?>)">
              <path class="campus-building-side campus-building-side--pertanian" d="M238 71 L286 47 V130 L238 154 Z"></path>
              <path class="campus-building-front campus-building-front--pertanian" d="M14 63 L238 71 V154 L14 146 Z"></path>
              <path class="campus-building-roof campus-building-roof--pertanian campus-roof-hip-front" d="M8 61 L56 25 L158 29 L238 71 Z"></path>
              <path class="campus-building-roof campus-building-roof--pertanian campus-roof-hip-side" d="M56 25 L282 33 L238 71 L158 29 Z"></path>
              <path class="campus-roof-eave-front campus-roof-eave-front--pertanian" d="M8 61 L238 71 V79 L8 69 Z"></path>
              <path class="campus-roof-eave-side" d="M238 71 L282 33 V42 L238 79 Z"></path>
              <path class="campus-roof-ridge" d="M56 25 L158 29"></path>
              <path class="campus-building-plinth" d="M14 146 L238 154 L286 130"></path>
              <g class="campus-building-detail-layer" aria-hidden="true" pointer-events="none">
                <path class="campus-building-floor-lines" d="M16 91 L238 99 M16 119 L238 127 M238 99 L286 75 M238 127 L286 103"></path>
                <path class="campus-building-window campus-building-window--pertanian" d="M30 74 L45 75 V89 L30 88 Z M62 75 L77 76 V90 L62 89 Z M91 76 L106 77 V91 L91 90 Z M177 79 L192 80 V94 L177 93 Z M205 80 L220 81 V95 L205 94 Z M226 81 L236 81 V96 L226 96 Z M30 101 L45 102 V116 L30 115 Z M62 102 L77 103 V117 L62 116 Z M91 103 L106 104 V118 L91 117 Z M177 106 L192 107 V121 L177 120 Z M205 107 L220 108 V122 L205 121 Z M226 108 L236 108 V123 L226 123 Z M30 128 L45 129 V143 L30 142 Z M62 129 L77 130 V144 L62 143 Z M91 130 L106 131 V145 L91 144 Z M177 133 L192 134 V148 L177 147 Z M205 134 L220 135 V149 L205 148 Z M226 135 L236 135 V150 L226 150 Z"></path>
                <path class="campus-facade-feature-panel campus-facade-feature-panel--pertanian" d="M111 73 L161 75 V119 L111 117 Z"></path>
                <path class="campus-facade-feature-lines" d="M120 74 V117 M130 74 V118 M140 75 V118 M150 75 V119 M111 87 L161 89 M111 101 L161 103"></path>
                <path class="campus-building-door" d="M137 123 L162 124 V149 L137 148 Z"></path>
                <path class="campus-building-side-window" d="M251 74 L267 66 V85 L251 93 Z M251 99 L267 91 V110 L251 118 Z M251 126 L267 118 V137 L251 145 Z"></path>
              </g>
            </g>
            <text class="campus-building-label campus-building-label--pertanian" x="<?= $labelX ?>" y="<?= $y - 20 ?>">
              <tspan x="<?= $labelX ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $labelX ?>" dy="1em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
            </text>
          <?php elseif ($geometry['style'] === 'sastra'): ?>
            <?php $labelX = $x + 145; ?>
            <g class="campus-building-art campus-building-art--sastra" transform="translate(<?= $x ?> <?= $y ?>)">
              <path class="campus-building-side campus-building-side--sastra" d="M230 68 L280 40 V126 L230 152 Z"></path>
              <path class="campus-building-front campus-building-front--sastra" d="M14 59 L230 68 V152 L14 143 Z"></path>
              <path class="campus-building-roof campus-building-roof--sastra campus-roof-hip-front" d="M10 58 L55 31 L176 35 L230 68 Z"></path>
              <path class="campus-building-roof campus-building-roof--sastra campus-roof-hip-side" d="M55 31 L280 40 L230 68 L176 35 Z"></path>
              <path class="campus-roof-eave-front campus-roof-eave-front--sastra" d="M10 58 L230 68 V76 L10 66 Z"></path>
              <path class="campus-roof-eave-side" d="M230 68 L280 40 V48 L230 76 Z"></path>
              <path class="campus-building-plinth" d="M14 143 L230 152 L280 126"></path>
              <g class="campus-building-detail-layer" aria-hidden="true" pointer-events="none">
                <path class="campus-building-floor-lines" d="M16 88 L230 97 M16 116 L230 125 M230 97 L280 71 M230 125 L280 99"></path>
                <path class="campus-building-window campus-building-window--sastra" d="M29 70 L44 71 V86 L29 85 Z M59 71 L74 72 V87 L59 86 Z M88 72 L103 73 V88 L88 87 Z M171 76 L186 77 V92 L171 91 Z M199 77 L214 78 V93 L199 92 Z M218 78 L228 78 V93 L218 93 Z M29 98 L44 99 V114 L29 113 Z M59 99 L74 100 V115 L59 114 Z M88 100 L103 101 V116 L88 115 Z M171 104 L186 105 V120 L171 119 Z M199 105 L214 106 V121 L199 120 Z M218 106 L228 106 V121 L218 121 Z M29 126 L44 127 V142 L29 141 Z M59 127 L74 128 V143 L59 142 Z M88 128 L103 129 V143 L88 142 Z M171 132 L186 133 V147 L171 146 Z M199 133 L214 134 V148 L199 147 Z M218 134 L228 134 V149 L218 149 Z"></path>
                <path class="campus-building-door" d="M129 120 L155 121 V148 L129 147 Z"></path>
                <path class="campus-entrance-portico-side campus-entrance-portico-side--sastra" d="M118 109 L105 119 V143 L118 151 Z"></path>
                <path class="campus-entrance-portico-front campus-entrance-portico-front--sastra" d="M118 109 L166 111 V153 L118 151 Z"></path>
                <path class="campus-entrance-door campus-entrance-door--sastra" d="M130 123 L154 124 V150 L130 149 Z"></path>
                <path class="campus-entrance-portico-roof campus-entrance-portico-roof--sastra" d="M108 107 L158 109 L178 95 L129 94 Z"></path>
                <path class="campus-entrance-portico-eave campus-entrance-portico-eave--sastra" d="M108 107 L158 109 V116 L108 114 Z M158 109 L178 95 V102 L158 116 Z"></path>
                <path class="campus-entrance-column campus-entrance-column--sastra" d="M122 116 V147 M162 118 V149"></path>
                <path class="campus-building-side-window" d="M243 74 L260 65 V85 L243 94 Z M243 103 L260 94 V114 L243 123 Z M243 126 L260 117 V136 L243 145 Z"></path>
              </g>
            </g>
            <text class="campus-building-label" x="<?= $labelX ?>" y="<?= $y + 174 ?>">
              <tspan x="<?= $labelX ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $labelX ?>" dy="1em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
            </text>
          <?php elseif ($geometry['style'] === 'perpustakaan'): ?>
            <?php $labelX = $x + 152; ?>
            <g class="campus-building-art campus-building-art--perpustakaan" transform="translate(<?= $x ?> <?= $y ?>)">
              <path class="campus-building-side campus-building-side--perpustakaan" d="M276 58 L325 31 V116 L276 141 Z"></path>
              <path class="campus-building-front campus-building-front--perpustakaan" d="M16 48 L276 58 V141 L16 131 Z"></path>
              <path class="campus-building-roof campus-building-roof--perpustakaan" d="M16 42 L61 18 L325 24 L276 51 Z"></path>
              <path class="campus-roof-parapet-front campus-roof-parapet-front--library" d="M16 42 L276 51 V58 L16 48 Z"></path>
              <path class="campus-roof-parapet-side campus-roof-parapet-side--library" d="M276 51 L325 24 V31 L276 58 Z"></path>
              <path class="campus-building-plinth" d="M16 131 L276 141 L325 116"></path>
              <g class="campus-building-detail-layer" aria-hidden="true" pointer-events="none">
                <path class="campus-library-glass" d="M27 58 L263 67 V126 L27 117 Z"></path>
                <path class="campus-building-floor-lines campus-library-floor-lines" d="M27 80 L263 89 M27 102 L263 111"></path>
                <path class="campus-library-mullions" d="M54 59 L54 118 M82 60 L82 119 M110 61 L110 120 M190 64 L190 123 M218 65 L218 124 M245 66 L245 125 M27 80 L263 89 M27 102 L263 111"></path>
                <path class="campus-facade-feature-panel campus-facade-feature-panel--library" d="M127 56 L177 58 V103 L127 101 Z"></path>
                <path class="campus-facade-feature-lines" d="M135 57 V101 M144 57 V102 M153 57 V102 M162 58 V102 M127 69 L177 71 M127 81 L177 83 M127 92 L177 94"></path>
                <path class="campus-library-door" d="M139 105 L169 106 V137 L139 136 Z"></path>
                <path class="campus-library-canopy" d="M128 103 L171 105 L185 96 L142 94 Z"></path>
                <path class="campus-library-canopy-edge" d="M128 103 L171 105 V110 L128 108 Z M171 105 L185 96 V101 L171 110 Z"></path>
                <path class="campus-building-side-window" d="M288 54 L306 44 V64 L288 74 Z M288 82 L306 72 V92 L288 102 Z M288 110 L306 100 V119 L288 128 Z"></path>
              </g>
            </g>
            <text class="campus-building-label campus-building-label--library" x="<?= $labelX ?>" y="<?= $y - 32 ?>">
              <tspan x="<?= $labelX ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $labelX ?>" dy="1em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
            </text>
          <?php elseif ($geometry['style'] === 'legacy'): ?>
            <?php
              $left = $x + 10;
              $right = $x + $width - 10;
              $frontRatios = [
                  'teknik' => 0.76,
                  'fmipa' => 0.72,
                  'pertanian' => 0.73,
                  'sastra' => 0.74,
                  'perpustakaan' => 0.79,
              ];
              $center = ($left + $right) / 2;
              $cx = $left + (($right - $left) * $frontRatios[$geometry['style']]);
              $top = $y + 34;
              $roofDepth = $geometry['style'] === 'pertanian' ? 26 : 12;
              $wallDepth = (int) round(
                  $height * ($geometry['style'] === 'perpustakaan' ? 0.43 : 0.47)
              );
              $frontY = $top + $roofDepth;
              $bottomY = $frontY + $wallDepth;
              $styleClass = $campusMapEscape($geometry['style']);
              $frontSpan = $cx - $left;
              $sideSpan = $right - $cx;
              $windowCount = $geometry['style'] === 'perpustakaan' ? 0 : 7;
              $windowWidth = 9;
              $windowInset = 11;
              $windowGap = $windowCount > 1
                  ? ($frontSpan - (2 * $windowInset) - ($windowCount * $windowWidth)) / ($windowCount - 1)
                  : 0;
              $windowHeight = 15;
              $doorWidth = $geometry['style'] === 'perpustakaan'
                  ? 38
                  : ($geometry['style'] === 'teknik' ? 30 : 24);
              $doorX = $left + ($frontSpan * 0.66);
              $doorY = $top + 12 + ($roofDepth * (($doorX - $left) / $frontSpan)) + ($wallDepth * 0.52);
              $doorSkew = $roofDepth * ($doorWidth / $frontSpan);
            ?>
            <path class="campus-building-side campus-building-side--<?= $styleClass ?>" d="M<?= $cx ?> <?= $frontY ?> L<?= $right ?> <?= $top ?> V<?= $top + $wallDepth ?> L<?= $cx ?> <?= $bottomY ?> Z"></path>
            <path class="campus-building-front campus-building-front--<?= $styleClass ?>" d="M<?= $left ?> <?= $top ?> L<?= $cx ?> <?= $frontY ?> V<?= $bottomY ?> L<?= $left ?> <?= $top + $wallDepth ?> Z"></path>
            <path class="campus-building-roof campus-building-roof--<?= $styleClass ?>" d="M<?= $left ?> <?= $top ?> L<?= $cx ?> <?= $top - $roofDepth ?> L<?= $right ?> <?= $top ?> L<?= $cx ?> <?= $frontY ?> Z"></path>
            <path class="campus-building-roof-edge" d="M<?= $left ?> <?= $top ?> L<?= $cx ?> <?= $frontY ?> L<?= $right ?> <?= $top ?>"></path>
            <path class="campus-building-plinth" d="M<?= $left ?> <?= $top + $wallDepth - 5 ?> L<?= $cx ?> <?= $bottomY - 5 ?> L<?= $right ?> <?= $top + $wallDepth - 5 ?>"></path>
            <g class="campus-building-detail-layer" aria-hidden="true" pointer-events="none">
              <?php if ($geometry['style'] !== 'perpustakaan'): ?>
                <?php for ($row = 0; $row < 3; $row++): ?>
                  <?php for ($column = 0; $column < $windowCount; $column++): ?>
                    <?php
                      $windowX = $left + $windowInset + ($column * ($windowWidth + $windowGap));
                      $windowY = $top + 7 + ($row * 20)
                          + ($roofDepth * (($windowX - $left) / $frontSpan));
                      $windowSkew = $roofDepth * ($windowWidth / $frontSpan);
                    ?>
                    <?php if ($row !== 2 || $column !== 5): ?>
                      <path class="campus-building-window campus-building-window--<?= $styleClass ?>" d="M<?= $windowX ?> <?= $windowY ?> L<?= $windowX + $windowWidth ?> <?= $windowY + $windowSkew ?> V<?= $windowY + $windowSkew + $windowHeight ?> L<?= $windowX ?> <?= $windowY + $windowHeight ?> Z"></path>
                      <path class="campus-building-window-glint" d="M<?= $windowX + 2 ?> <?= $windowY + 2 ?> l<?= max(3, $windowWidth - 5) ?> <?= max(1, $windowSkew - 1) ?>"></path>
                    <?php endif; ?>
                  <?php endfor; ?>
                <?php endfor; ?>
                <?php for ($column = 0; $column < 2; $column++): ?>
                  <?php
                    $sideWindowX = $cx + 11 + ($column * (($sideSpan - 38) / 2));
                    $sideWindowY = $frontY - ($roofDepth * (($sideWindowX - $cx) / $sideSpan)) + 15;
                    $sideWindowWidth = 13;
                    $sideWindowSkew = $roofDepth * ($sideWindowWidth / $sideSpan);
                  ?>
                  <path class="campus-building-side-window" d="M<?= $sideWindowX ?> <?= $sideWindowY ?> L<?= $sideWindowX + $sideWindowWidth ?> <?= $sideWindowY - $sideWindowSkew ?> V<?= $sideWindowY - $sideWindowSkew + 25 ?> L<?= $sideWindowX ?> <?= $sideWindowY + 25 ?> Z"></path>
                <?php endfor; ?>
              <?php else: ?>
                <path class="campus-library-glass" d="M<?= $left + 20 ?> <?= $top + 13 ?> L<?= $cx - 8 ?> <?= $frontY + 13 ?> V<?= $bottomY - 11 ?> L<?= $left + 20 ?> <?= $top + $wallDepth - 11 ?> Z"></path>
                <path class="campus-library-mullions" d="M<?= $left + 55 ?> <?= $top + 20 ?> V<?= $top + $wallDepth - 14 ?> M<?= $left + 88 ?> <?= $top + 26 ?> V<?= $top + $wallDepth - 14 ?> M<?= $left + 121 ?> <?= $top + 32 ?> V<?= $top + $wallDepth - 14 ?> M<?= $left + 18 ?> <?= $top + 39 ?> L<?= $cx - 8 ?> <?= $frontY + 39 ?> M<?= $left + 18 ?> <?= $top + 60 ?> L<?= $cx - 8 ?> <?= $frontY + 60 ?>"></path>
                <?php for ($column = 0; $column < 2; $column++): ?>
                  <?php
                    $sideWindowX = $cx + 11 + ($column * (($sideSpan - 38) / 2));
                    $sideWindowY = $frontY - ($roofDepth * (($sideWindowX - $cx) / $sideSpan)) + 15;
                    $sideWindowSkew = $roofDepth * (13 / $sideSpan);
                  ?>
                  <path class="campus-building-side-window" d="M<?= $sideWindowX ?> <?= $sideWindowY ?> L<?= $sideWindowX + 13 ?> <?= $sideWindowY - $sideWindowSkew ?> V<?= $sideWindowY - $sideWindowSkew + 25 ?> L<?= $sideWindowX ?> <?= $sideWindowY + 25 ?> Z"></path>
                <?php endfor; ?>
              <?php endif; ?>

              <?php if ($geometry['style'] !== 'perpustakaan'): ?>
                <path class="campus-building-door" d="M<?= $doorX ?> <?= $doorY ?> L<?= $doorX + $doorWidth ?> <?= $doorY + $doorSkew ?> V<?= $bottomY - 5 ?> L<?= $doorX ?> <?= $bottomY - 5 ?> Z"></path>
              <?php endif; ?>

              <?php if ($geometry['style'] === 'teknik'): ?>
                <path class="campus-facade-fin" d="M<?= $left + 12 ?> <?= $top + 10 ?> L<?= $left + 20 ?> <?= $top + 10 + ($roofDepth * 8 / $frontSpan) ?> V<?= $bottomY - 5 ?> L<?= $left + 12 ?> <?= $bottomY - 5 ?> Z"></path>
                <path class="campus-facade-canopy" d="M<?= $doorX - 10 ?> <?= $doorY - 5 ?> L<?= $doorX + $doorWidth + 10 ?> <?= $doorY - 5 + $doorSkew ?> L<?= $doorX + $doorWidth + 10 ?> <?= $doorY + 3 + $doorSkew ?> L<?= $doorX - 10 ?> <?= $doorY + 3 ?> Z"></path>
                <text class="campus-entrance-sign" x="<?= $doorX + ($doorWidth / 2) ?>" y="<?= $doorY + 2 ?>">FAKULTAS TEKNIK</text>
              <?php elseif ($geometry['style'] === 'fmipa'): ?>
                <?php
                  $panelLeft = $center - 27;
                  $panelRight = $center + 27;
                  $panelLeftTop = $top + 7 + ($roofDepth * (($panelLeft - $left) / $frontSpan));
                  $panelRightTop = $top + 7 + ($roofDepth * (($panelRight - $left) / $frontSpan));
                  $panelLeftBottom = $top + $wallDepth + ($roofDepth * (($panelLeft - $left) / $frontSpan));
                  $panelRightBottom = $top + $wallDepth + ($roofDepth * (($panelRight - $left) / $frontSpan));
                ?>
                <path class="campus-fmipa-center" d="M<?= $panelLeft ?> <?= $panelLeftTop ?> L<?= $panelRight ?> <?= $panelRightTop ?> L<?= $panelRight ?> <?= $panelRightBottom ?> L<?= $panelLeft ?> <?= $panelLeftBottom ?> Z"></path>
                <path class="campus-fmipa-lattice" d="M<?= $panelLeft + 9 ?> <?= $panelLeftTop + 3 ?> L<?= $panelLeft + 9 ?> <?= $panelLeftBottom - 3 ?> M<?= $panelLeft + 18 ?> <?= $panelLeftTop + 4 ?> L<?= $panelLeft + 18 ?> <?= $panelLeftBottom - 3 ?> M<?= $panelLeft + 36 ?> <?= $panelRightTop + 4 ?> L<?= $panelLeft + 36 ?> <?= $panelRightBottom - 3 ?> M<?= $panelLeft + 45 ?> <?= $panelRightTop + 3 ?> L<?= $panelLeft + 45 ?> <?= $panelRightBottom - 3 ?> M<?= $panelLeft ?> <?= $panelLeftTop + 24 ?> L<?= $panelRight ?> <?= $panelRightTop + 24 ?> M<?= $panelLeft ?> <?= $panelLeftTop + 48 ?> L<?= $panelRight ?> <?= $panelRightTop + 48 ?>"></path>
                <path class="campus-building-door" d="M<?= $doorX ?> <?= $doorY ?> L<?= $doorX + $doorWidth ?> <?= $doorY + $doorSkew ?> V<?= $bottomY - 5 ?> L<?= $doorX ?> <?= $bottomY - 5 ?> Z"></path>
                <path class="campus-facade-academic-band" d="M<?= $left + 8 ?> <?= $top + 4 ?> L<?= $cx - 8 ?> <?= $frontY + 4 ?> M<?= $left + 8 ?> <?= $top + 8 ?> L<?= $cx - 8 ?> <?= $frontY + 8 ?>"></path>
              <?php elseif ($geometry['style'] === 'pertanian'): ?>
                <path class="campus-roof-terracotta" d="M<?= $left + 25 ?> <?= $top + 2 ?> L<?= $cx ?> <?= $top - $roofDepth + 5 ?> L<?= $right - 25 ?> <?= $top + 2 ?> L<?= $cx ?> <?= $frontY + 5 ?> Z"></path>
                <path class="campus-roof-tiles" d="M<?= $left + 48 ?> <?= $top + 4 ?> L<?= $cx ?> <?= $top - $roofDepth + 8 ?> M<?= $left + 72 ?> <?= $top + 7 ?> L<?= $cx ?> <?= $top - $roofDepth + 12 ?> M<?= $cx ?> <?= $top - $roofDepth + 8 ?> L<?= $right - 48 ?> <?= $top + 4 ?> M<?= $cx ?> <?= $top - $roofDepth + 12 ?> L<?= $right - 72 ?> <?= $top + 7 ?>"></path>
              <?php elseif ($geometry['style'] === 'sastra'): ?>
                <path class="campus-sastra-portico" d="M<?= $doorX - 16 ?> <?= $doorY + 1 ?> V<?= $bottomY - 5 ?> M<?= $doorX + $doorWidth + 16 ?> <?= $doorY + $doorSkew + 1 ?> V<?= $bottomY - 5 ?> M<?= $doorX - 21 ?> <?= $doorY ?> L<?= $doorX + $doorWidth + 21 ?> <?= $doorY + $doorSkew ?>"></path>
                <path class="campus-facade-cultural-arch" d="M<?= $doorX - 8 ?> <?= $doorY + 3 ?> Q<?= $doorX + 10 ?> <?= $doorY - 20 ?> <?= $doorX + $doorWidth + 8 ?> <?= $doorY + $doorSkew + 3 ?>"></path>
              <?php elseif ($geometry['style'] === 'perpustakaan'): ?>
                <path class="campus-library-door" d="M<?= $doorX ?> <?= $doorY ?> L<?= $doorX + $doorWidth ?> <?= $doorY + $doorSkew ?> V<?= $bottomY - 5 ?> L<?= $doorX ?> <?= $bottomY - 5 ?> Z"></path>
                <path class="campus-library-canopy" d="M<?= $doorX - 12 ?> <?= $doorY - 5 ?> L<?= $doorX + $doorWidth + 12 ?> <?= $doorY - 5 + $doorSkew ?> L<?= $doorX + $doorWidth + 12 ?> <?= $doorY + 2 + $doorSkew ?> L<?= $doorX - 12 ?> <?= $doorY + 2 ?> Z"></path>
                <path class="campus-library-book-mark" d="M<?= $left + 18 ?> <?= $top + 17 ?> l11 5 v13 l-11 -5 Z M<?= $left + 29 ?> <?= $top + 22 ?> l11 -5 v13 l-11 5 Z"></path>
              <?php endif; ?>
              </g>
            <text class="campus-building-label" x="<?= $center ?>" y="<?= $bottomY + 16 ?>">
              <tspan x="<?= $center ?>" dy="0"><?= $campusMapEscape($geometry['label'][0]) ?></tspan>
              <tspan x="<?= $center ?>" dy="1em"><?= $campusMapEscape($geometry['label'][1]) ?></tspan>
            </text>
          <?php endif; ?>
          </g>
        </g>
      <?php endforeach; ?>
    </svg>
    </div>

    <section
      class="campus-map-report-panel"
      id="campus-map-report-panel"
      data-campus-report-panel
      aria-live="polite"
      aria-busy="false"
      hidden
    >
      <div data-campus-report-content></div>
      <button class="campus-map-report-close" type="button" data-campus-report-close aria-label="Tutup daftar laporan">×</button>
    </section>
  </div>
</section>
