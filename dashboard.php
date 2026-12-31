
<?php
session_start();
require_once __DIR__ . '/config/database.php';

date_default_timezone_set('Asia/Jakarta');

if (empty($_SESSION['ID_petugas'])) {
    header('Location: login.php');
    exit;
}

function dataDashboard($collection, $filter = []) {
    global $manager, $database;

    $query = new MongoDB\Driver\Query($filter);

    return $manager->executeQuery(
        $database . '.' . $collection,
        $query
    )->toArray();
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($value) {
    return 'Rp ' . number_format($value, 0, ',', '.');
}

function icon($name) {
    return '<span class="material-symbols-outlined">'
        . e($name) . '</span>';
}

$kapasitas = [
    'Motor' => 200,
    'Mobil' => 50,
    'Truk' => 15
];

$tarif = [
    'Motor' => 100,
    'Mobil' => 200,
    'Truk' => 300
];

$ikonJenis = [
    'Motor' => 'two_wheeler',
    'Mobil' => 'directions_car',
    'Truk' => 'local_shipping'
];

$terisi = [
    'Motor' => 0,
    'Mobil' => 0,
    'Truk' => 0
];

$kendaraan = [];
$pelanggan = [];

foreach (dataDashboard('kendaraan') as $k) {
    $kendaraan[$k->ID_kendaraan] = $k;
}

foreach (dataDashboard('pelanggan') as $p) {
    $pelanggan[$p->ID_pelanggan] = $p;
}

$parkirAktif = dataDashboard('parkir', [
    'Waktu_keluar' => null
]);

foreach ($parkirAktif as $p) {
    $jenis = $kendaraan[$p->ID_kendaraan]->Jenis_kendaraan ?? '';

    if (isset($terisi[$jenis])) {
        $terisi[$jenis]++;
    }
}

$awalHari = new DateTimeImmutable('today');
$akhirHari = $awalHari->modify('+1 day');

$rentangHari = [
    '$gte' => new MongoDB\BSON\UTCDateTime(
        $awalHari->getTimestamp() * 1000
    ),
    '$lt' => new MongoDB\BSON\UTCDateTime(
        $akhirHari->getTimestamp() * 1000
    )
];

$masukHariIni = count(dataDashboard('parkir', [
    'Waktu_masuk' => $rentangHari
]));

$keluarHariIni = count(dataDashboard('parkir', [
    'Waktu_keluar' => $rentangHari
]));

$pembayaranHariIni = dataDashboard('pembayaran', [
    'Tanggal_bayar' => $rentangHari
]);

$pendapatan = 0;

foreach ($pembayaranHariIni as $b) {
    $pendapatan += (int) $b->Total_biaya;
}

$totalAktif = count($parkirAktif);
$totalKapasitas = array_sum($kapasitas);
$slotKosong = max(0, $totalKapasitas - $totalAktif);

$nama = $_SESSION['Nama_petugas'] ?? 'Petugas';

$dataPetugas = dataDashboard('petugas', [
    'ID_petugas' => $_SESSION['ID_petugas']
]);

$shift = $dataPetugas[0]->shift ?? '-';

$inisial = strtoupper(substr($nama, 0, 2));

$hari = [
    'Minggu', 'Senin', 'Selasa', 'Rabu',
    'Kamis', 'Jumat', 'Sabtu'
];

$bulan = [
    1 => 'Jan', 'Feb', 'Mar', 'Apr',
    'Mei', 'Jun', 'Jul', 'Agu',
    'Sep', 'Okt', 'Nov', 'Des'
];

$tanggal = $hari[date('w')] . ', '
    . date('d') . ' '
    . $bulan[(int) date('n')] . ' '
    . date('Y');

$menu = [
    'Data Parkir' => [
        ['dashboard.php', 'dashboard', 'Dashboard'],
        ['kendaraan_masuk.php', 'login', 'Kendaraan Masuk'],
        ['kendaraan_keluar.php', 'logout', 'Kendaraan Keluar']
    ],
    'Data Master' => [
        ['pelanggan.php', 'group', 'Data Pelanggan'],
        ['kendaraan.php', 'directions_car', 'Data Kendaraan']
    ],
    'Keuangan & Laporan' => [
        ['pembayaran.php', 'payments', 'Data Pembayaran'],
        ['laporan.php', 'receipt_long', 'Data Laporan']
    ]
];

$statistik = [
    [
        'Kendaraan di Area',
        $totalAktif,
        'Dari total 265 kapasitas',
        'local_parking',
        'brown'
    ],
    [
        'Slot Tersedia',
        $slotKosong,
        'Siap menampung kendaraan masuk',
        'check_circle',
        'teal'
    ],
    [
        'Masuk Hari Ini',
        $masukHariIni,
        $keluarHariIni . ' kendaraan sudah keluar',
        'login',
        'blue'
    ],
    [
        'Pendapatan Hari Ini',
        rupiah($pendapatan),
        'Pembayaran Tunai dan QRIS',
        'payments',
        'green'
    ]
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard Utama — SiParkir</title>

    <link rel="stylesheet"
          href="assets/css/operasional.css">

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">
</head>

<body>

<div class="app-layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="sidebar-top">

            <div class="brand">
                <div class="brand-icon">
                    <?= icon('local_parking') ?>
                </div>

                <div>
                    <strong>SiParkir</strong>
                    <small>UNIDA Gontor • Pos Utama</small>
                </div>
            </div>

            <nav>

                <?php foreach ($menu as $judul => $items): ?>

                    <div class="nav-group">

                        <div class="nav-label">
                            <?= e($judul) ?>
                        </div>

                        <?php foreach ($items as $item): ?>

                            <a href="<?= e($item[0]) ?>"
                               class="nav-link <?= $item[0] === 'dashboard.php' ? 'active' : '' ?>">

                                <?= icon($item[1]) ?>
                                <?= e($item[2]) ?>

                            </a>

                        <?php endforeach; ?>

                    </div>

                <?php endforeach; ?>

            </nav>

        </div>

        <div class="profile">

            <div class="avatar">
                <?= e($inisial) ?>
            </div>

            <div class="profile-info">
                <strong><?= e($nama) ?></strong>
                <small>Petugas • Shift <?= e($shift) ?></small>
            </div>

            <form action="logout.php" method="POST">

                <?php if (!empty($_SESSION['csrf_token'])): ?>
                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">
                <?php endif; ?>

                <button class="logout-button"
                        title="Logout"
                        aria-label="Logout">

                    <?= icon('power_settings_new') ?>

                </button>

            </form>

        </div>

    </aside>

    <!-- AREA UTAMA -->

    <div class="workspace">

        <header class="topbar">

            <div>

                <h1>Dashboard Operasional</h1>

                <p>
                    <?= e($tanggal) ?> •
                    Diperbarui pukul <?= date('H:i') ?> WIB
                </p>

            </div>

            <div class="header-actions">

                <a href="kendaraan_keluar.php?id_parkir=<?= urlencode($p->ID_parkir) ?>"
                   class="button button-secondary">

                    <?= icon('payments') ?>
                    Kendaraan Keluar

                </a>

                <a href="kendaraan_masuk.php"
                   class="button button-primary">

                    <?= icon('add_circle') ?>
                    Catat Kendaraan Masuk

                </a>

            </div>

        </header>

        <main class="main-content">

            <!-- STATISTIK -->

            <section class="stat-grid">

                <?php foreach ($statistik as $s): ?>

                    <article class="stat-card">

                        <div class="stat-header">

                            <span><?= e($s[0]) ?></span>

                            <div class="stat-icon <?= e($s[4]) ?>">
                                <?= icon($s[3]) ?>
                            </div>

                        </div>

                        <div class="stat-value <?= $s[4] === 'teal' ? 'text-teal' : '' ?>">
                            <?= e($s[1]) ?>
                        </div>

                        <p><?= e($s[2]) ?></p>

                    </article>

                <?php endforeach; ?>

            </section>

            <!-- KAPASITAS PARKIR -->

            <section class="panel">

                <div class="panel-header">

                    <h2>Ketersediaan Slot per Jenis Kendaraan</h2>

                    <span>Tarif dihitung per menit</span>

                </div>

                <div class="capacity-grid">

                    <?php foreach ($kapasitas as $jenis => $maksimal): ?>

                        <?php
                        $jumlah = $terisi[$jenis];
                        $kosong = max(0, $maksimal - $jumlah);
                        $persen = min(100, $jumlah / $maksimal * 100);

                        $status = 'Tersedia';
                        $warna = 'available';

                        if ($persen >= 100) {
                            $status = 'Penuh';
                            $warna = 'full';
                        } elseif ($persen >= 70) {
                            $status = 'Hampir Penuh';
                            $warna = 'warning';
                        }
                        ?>

                        <article class="capacity-card">

                            <div class="capacity-header">

                                <div class="vehicle-icon">
                                    <?= icon($ikonJenis[$jenis]) ?>
                                </div>

                                <div class="vehicle-info">

                                    <h3><?= e($jenis) ?></h3>

                                    <p>
                                        <?= rupiah($tarif[$jenis]) ?>/menit
                                    </p>

                                </div>

                                <span class="badge <?= $warna ?>">
                                    <?= e($status) ?>
                                </span>

                            </div>

                            <div class="capacity-number">
                                <?= $kosong ?> slot kosong
                            </div>

                            <div class="progress-track">

                                <div class="progress-fill <?= $warna ?>"
                                     style="width: <?= $persen ?>%">
                                </div>

                            </div>

                            <p class="capacity-description">
                                <?= $jumlah ?> / <?= $maksimal ?> terisi
                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

            </section>

            <!-- TABEL PARKIR AKTIF -->

            <section class="panel parking-panel">

                <div class="table-header">

                    <div>

                        <h2>Kendaraan Sedang Parkir</h2>

                        <p>
                            Cari kode tiket atau nomor plat kendaraan.
                        </p>

                    </div>

                    <div class="table-tools">

                        <select id="filterJenis"
                                onchange="filterParkir()">

                            <option value="">Semua</option>
                            <option value="Motor">Motor</option>
                            <option value="Mobil">Mobil</option>
                            <option value="Truk">Truk</option>

                        </select>

                        <div class="search-box">

                            <?= icon('search') ?>

                            <input type="search"
                                   id="searchParkir"
                                   placeholder="Cari kendaraan..."
                                   oninput="filterParkir()">

                        </div>

                    </div>

                </div>

                <div class="table-scroll">

                    <table id="tabelParkir">

                        <thead>

                            <tr>
                                <th>Kode Tiket</th>
                                <th>Nomor Plat</th>
                                <th>Jenis</th>
                                <th>Pelanggan</th>
                                <th>Waktu Masuk</th>
                                <th>Durasi</th>
                                <th>Estimasi Biaya</th>
                                <th>Aksi</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($parkirAktif as $p): ?>

                                <?php
                                $k = $kendaraan[$p->ID_kendaraan] ?? null;

                                $jenis = $k->Jenis_kendaraan ?? '-';

                                $pemilik = $pelanggan[
                                    $k->ID_pelanggan ?? ''
                                ]->Nama_pelanggan ?? '-';

                                $waktu = $p->Waktu_masuk
                                    ->toDateTime()
                                    ->setTimezone(
                                        new DateTimeZone('Asia/Jakarta')
                                    );

                                $durasi = max(
                                    1,
                                    (int) ceil(
                                        (time() - $waktu->getTimestamp()) / 60
                                    )
                                );

                                $biaya = $durasi * ($tarif[$jenis] ?? 0);
                                ?>

                                <tr class="parking-row"
                                    data-jenis="<?= e($jenis) ?>">

                                    <td class="ticket-id">
                                        <?= e($p->ID_parkir) ?>
                                    </td>

                                    <td>
                                        <?= e($k->No_plat ?? '-') ?>
                                    </td>

                                    <td>
                                        <span class="vehicle-badge">
                                            <?= e($jenis) ?>
                                        </span>
                                    </td>

                                    <td><?= e($pemilik) ?></td>

                                    <td>
                                        <?= $waktu->format('H:i') ?> WIB
                                    </td>

                                    <td><?= $durasi ?> menit</td>

                                    <td class="price">
                                        <?= rupiah($biaya) ?>
                                    </td>

                                    <td>

                                        <a class="action-link"
                                           href="kendaraan_keluar.php">

                                            Proses Keluar

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <tr id="emptyRow"
                                <?= $totalAktif > 0 ? 'hidden' : '' ?>>

                                <td colspan="8" class="empty-state">

                                    <?= icon('local_parking') ?>

                                    <strong>
                                        Tidak ada kendaraan ditemukan
                                    </strong>

                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

                <div class="table-footer">

                    <span id="jumlahTampil">
                        Menampilkan <?= $totalAktif ?> kendaraan aktif
                    </span>

                    <span>
                        Motor Rp100 • Mobil Rp200 • Truk Rp300/menit
                    </span>

                </div>

            </section>

        </main>

    </div>

</div>

<script>

function filterParkir() {

    const keyword = document
        .getElementById('searchParkir')
        .value.toLowerCase();

    const jenis = document
        .getElementById('filterJenis')
        .value;

    let jumlah = 0;

    document.querySelectorAll('.parking-row').forEach(row => {

        const cocok =
            row.textContent.toLowerCase().includes(keyword)
            && (jenis === '' || row.dataset.jenis === jenis);

        row.hidden = !cocok;

        if (cocok) jumlah++;

    });

    document.getElementById('emptyRow').hidden = jumlah !== 0;

    document.getElementById('jumlahTampil').textContent =
        'Menampilkan ' + jumlah + ' kendaraan aktif';

}

</script>

</body>
</html>
