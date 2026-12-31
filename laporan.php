
<?php

session_start();

require_once __DIR__ . '/config/database.php';

date_default_timezone_set('Asia/Jakarta');

if (empty($_SESSION['ID_petugas'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {

    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );

}

function ambilData($collection, $filter = [], $options = []) {

    global $manager, $database;

    $query = new MongoDB\Driver\Query(
        $filter,
        $options
    );

    return $manager->executeQuery(
        $database . '.' . $collection,
        $query
    )->toArray();

}

function rupiah($nilai) {

    return 'Rp ' . number_format(
        $nilai, 0, ',', '.'
    );

}

function waktuWIB($waktu) {

    if (!$waktu instanceof MongoDB\BSON\UTCDateTime) {
        return '-';
    }

    return $waktu->toDateTime()
        ->setTimezone(new DateTimeZone('Asia/Jakarta'))
        ->format('d/m/Y H:i');

}

$tarif = [

    'Motor' => 100,

    'Mobil' => 200,

    'Truk' => 300

];

$error = '';

$sukses = $_SESSION['flash_laporan'] ?? '';

unset($_SESSION['flash_laporan']);

/* FILTER LAPORAN */

$jenisLaporan = $_GET['jenis'] ?? 'Harian';

$tanggal = $_GET['tanggal'] ?? date('Y-m-d');

if (!in_array(
    $jenisLaporan,
    ['Harian', 'Bulanan', 'Tahunan'],
    true
)) {

    $jenisLaporan = 'Harian';

}

$zona = new DateTimeZone('Asia/Jakarta');

$acuan = DateTimeImmutable::createFromFormat(
    '!Y-m-d',
    $tanggal,
    $zona
);

if (!$acuan || $acuan->format('Y-m-d') !== $tanggal) {

    $tanggal = date('Y-m-d');

    $acuan = new DateTimeImmutable(
        $tanggal,
        $zona
    );

}

/* PERIODE LAPORAN */

switch ($jenisLaporan) {

    case 'Bulanan':

        $awal = $acuan
            ->modify('first day of this month')
            ->setTime(0, 0, 0);

        $akhir = $awal->modify('+1 month');

        $periode = $awal->format('m/Y');

        break;

    case 'Tahunan':

        $awal = $acuan
            ->setDate(
                (int) $acuan->format('Y'),
                1,
                1
            )
            ->setTime(0, 0, 0);

        $akhir = $awal->modify('+1 year');

        $periode = $awal->format('Y');

        break;

    default:

        $awal = $acuan->setTime(0, 0, 0);

        $akhir = $awal->modify('+1 day');

        $periode = $awal->format('d/m/Y');

        break;

}

/* KONVERSI TANGGAL MONGODB */

$awalMongo = new MongoDB\BSON\UTCDateTime(
    $awal->getTimestamp() * 1000
);

$akhirMongo = new MongoDB\BSON\UTCDateTime(
    $akhir->getTimestamp() * 1000
);

/* AMBIL PEMBAYARAN SESUAI PERIODE */

$daftarPembayaran = ambilData(

    'pembayaran',

    [

        'Tanggal_bayar' => [

            '$gte' => $awalMongo,

            '$lt' => $akhirMongo

        ]

    ],

    [

        'sort' => ['Tanggal_bayar' => 1]

    ]

);

/* SIMPAN LAPORAN */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {

            throw new Exception(
                'Permintaan tidak valid.'
            );

        }

        if (empty($daftarPembayaran)) {

            throw new Exception(
                'Tidak ada transaksi pada periode ini.'
            );

        }

        $jumlahDisimpan = 0;

        $jumlahDilewati = 0;

        foreach ($daftarPembayaran as $b) {

            $sudahAda = ambilData('laporan', [

                'ID_pembayaran' => $b->ID_pembayaran,

                'Jenis_laporan' => $jenisLaporan

            ]);

            if (!empty($sudahAda)) {

                $jumlahDilewati++;

                continue;

            }

            $id = getNextId('laporan');

            $bulk = new MongoDB\Driver\BulkWrite();

            $bulk->insert([

                '_id' => $id,

                'ID_laporan' =>
                    sprintf('LP%03d', $id),

                'ID_pembayaran' =>
                    $b->ID_pembayaran,

                'Tanggal_laporan' =>
                    new MongoDB\BSON\UTCDateTime(
                        (int) floor(microtime(true) * 1000)
                    ),

                'Jenis_laporan' =>
                    $jenisLaporan,

                'Total_transaksi' =>
                    (int) $b->Total_biaya

            ]);

            $manager->executeBulkWrite(

                $database . '.laporan',

                $bulk

            );

            $jumlahDisimpan++;

        }

        $_SESSION['flash_laporan'] =
            $jumlahDisimpan .
            ' data laporan berhasil disimpan. ' .
            $jumlahDilewati .
            ' data sudah tercatat sebelumnya.';

        header(

            'Location: laporan.php?jenis=' .

            urlencode($jenisLaporan) .

            '&tanggal=' .

            urlencode($tanggal)

        );

        exit;

    } catch (MongoDB\Driver\Exception\Exception $ex) {

        error_log($ex->getMessage());

        $error =
            'Penyimpanan laporan gagal. Sebagian data mungkin sudah tersimpan.';

    } catch (Exception $ex) {

        $error = $ex->getMessage();

    }

}

/* DATA PARKIR */

$mapParkir = [];

foreach (ambilData('parkir') as $p) {

    $mapParkir[$p->ID_parkir] = $p;

}

/* DATA KENDARAAN */

$mapKendaraan = [];

foreach (ambilData('kendaraan') as $k) {

    $mapKendaraan[$k->ID_kendaraan] = $k;

}

/* STATISTIK LAPORAN */

$totalTransaksi = count($daftarPembayaran);

$totalPendapatan = 0;

$totalTunai = 0;

$totalQRIS = 0;

$jumlahTunai = 0;

$jumlahQRIS = 0;

foreach ($daftarPembayaran as $b) {

    $nominal = (int) $b->Total_biaya;

    $totalPendapatan += $nominal;

    $metode = strtolower(
        $b->Metode_pembayaran
    );

    if ($metode === 'tunai') {

        $totalTunai += $nominal;

        $jumlahTunai++;

    } elseif ($metode === 'qris') {

        $totalQRIS += $nominal;

        $jumlahQRIS++;

    }

}

$persenTunai = $totalPendapatan > 0

    ? ($totalTunai / $totalPendapatan) * 100

    : 0;

$persenQRIS = $totalPendapatan > 0

    ? ($totalQRIS / $totalPendapatan) * 100

    : 0;

$namaPetugas =
    $_SESSION['Nama_petugas'] ?? 'Petugas';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Data Laporan — SiParkir</title>

    <link rel="stylesheet"
          href="assets/css/operasional.css">

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">

    <style>

        @page {

            size: A4 landscape;

            margin: 12mm;

        }

    </style>

</head>

<body class="report-page">

<div class="app-layout">

    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="workspace">

        <!-- HEADER -->

        <header class="topbar">

            <div>

                <h1>Laporan Parkir</h1>

                <p>

                    <?= date('d/m/Y') ?> •

                    Rekapitulasi transaksi parkir dan pendapatan

                </p>

            </div>

            <div class="header-actions">

                <a href="kendaraan_keluar.php"
                   class="button button-secondary">

                    <span class="material-symbols-outlined">
                        payments
                    </span>

                    Kendaraan Keluar

                </a>

                <a href="kendaraan_masuk.php"
                   class="button button-primary">

                    <span class="material-symbols-outlined">
                        add_circle
                    </span>

                    Catat Kendaraan Masuk

                </a>

            </div>

        </header>

        <main class="main-content">

            <!-- KOP LAPORAN CETAK -->

            <div class="report-print-heading">

                <h1>SIPARKIR UNIDA GONTOR</h1>

                <h2>LAPORAN TRANSAKSI PARKIR</h2>

                <p>

                    Jenis Laporan:
                    <?= e($jenisLaporan) ?>

                </p>

                <p>

                    Periode:
                    <?= e($periode) ?>

                </p>

                <p>

                    Dicetak pada:
                    <?= date('d/m/Y H:i') ?> WIB

                </p>

            </div>

            <!-- NOTIFIKASI -->

            <?php if ($sukses): ?>

                <div class="alert-success">

                    <?= e($sukses) ?>

                </div>

            <?php endif; ?>

            <?php if ($error): ?>

                <div class="alert-error">

                    <?= e($error) ?>

                </div>

            <?php endif; ?>

            <!-- FILTER LAPORAN -->

            <section class="panel filter-panel">

                <div class="panel-header">

                    <h2>Filter Laporan</h2>

                    <span class="mode-badge">

                        <?= e($jenisLaporan) ?>

                    </span>

                </div>

                <form method="GET"
                      action="laporan.php"
                      class="report-filter">

                    <div class="field-group">

                        <label for="jenis">

                            Jenis Laporan

                        </label>

                        <select name="jenis"
                                id="jenis">

                            <?php foreach (
                                ['Harian', 'Bulanan', 'Tahunan']
                                as $jenis
                            ): ?>

                                <option
                                    value="<?= e($jenis) ?>"
                                    <?= $jenisLaporan === $jenis
                                        ? 'selected'
                                        : '' ?>>

                                    <?= e($jenis) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="field-group">

                        <label for="tanggal">

                            Tanggal Acuan

                        </label>

                        <input type="date"
                               name="tanggal"
                               id="tanggal"
                               value="<?= e($tanggal) ?>"
                               required>

                    </div>

                    <button type="submit"
                            class="button button-primary">

                        <span class="material-symbols-outlined">
                            filter_alt
                        </span>

                        Tampilkan Laporan

                    </button>

                    <a href="laporan.php"
                       class="button button-outline">

                        Reset

                    </a>

                </form>

                <div class="report-period">

                    Periode laporan:

                    <strong>

                        <?= e($jenisLaporan) ?>

                        —

                        <?= e($periode) ?>

                    </strong>

                </div>

            </section>

            <!-- STATISTIK -->

            <section class="report-stats">

                <article class="stat-card">

                    <div class="stat-header">

                        <span>Total Transaksi</span>

                        <div class="stat-icon brown">

                            <span class="material-symbols-outlined">
                                receipt_long
                            </span>

                        </div>

                    </div>

                    <div class="stat-value">

                        <?= $totalTransaksi ?>

                    </div>

                    <p>Transaksi pada periode terpilih</p>

                </article>

                <article class="stat-card">

                    <div class="stat-header">

                        <span>Total Pendapatan</span>

                        <div class="stat-icon teal">

                            <span class="material-symbols-outlined">
                                payments
                            </span>

                        </div>

                    </div>

                    <div class="stat-value">

                        <?= rupiah($totalPendapatan) ?>

                    </div>

                    <p>Pendapatan parkir tercatat</p>

                </article>

                <article class="stat-card">

                    <div class="stat-header">

                        <span>Pembayaran Tunai</span>

                        <div class="stat-icon brown">

                            <span class="material-symbols-outlined">
                                account_balance_wallet
                            </span>

                        </div>

                    </div>

                    <div class="stat-value">

                        <?= rupiah($totalTunai) ?>

                    </div>

                    <p>

                        <?= $jumlahTunai ?> transaksi

                    </p>

                </article>

                <article class="stat-card">

                    <div class="stat-header">

                        <span>Pembayaran QRIS</span>

                        <div class="stat-icon teal">

                            <span class="material-symbols-outlined">
                                qr_code_2
                            </span>

                        </div>

                    </div>

                    <div class="stat-value">

                        <?= rupiah($totalQRIS) ?>

                    </div>

                    <p>

                        <?= $jumlahQRIS ?> transaksi

                    </p>

                </article>

            </section>

            <!-- RINGKASAN METODE PEMBAYARAN -->

            <section class="panel">

                <div class="panel-header">

                    <h2>Ringkasan Pendapatan</h2>

                </div>

                <div class="report-summary">

                    <div>

                        <div class="report-method-row">

                            <strong>Tunai</strong>

                            <span>

                                <?= number_format(
                                    $persenTunai,
                                    1, ',', '.'
                                ) ?>%

                            </span>

                        </div>

                        <div class="report-method-track">

                            <div class="report-method-fill fill-tunai"
                                 style="width: <?= $persenTunai ?>%">

                            </div>

                        </div>

                    </div>

                    <div>

                        <div class="report-method-row">

                            <strong>QRIS</strong>

                            <span>

                                <?= number_format(
                                    $persenQRIS,
                                    1, ',', '.'
                                ) ?>%

                            </span>

                        </div>

                        <div class="report-method-track">

                            <div class="report-method-fill fill-qris"
                                 style="width: <?= $persenQRIS ?>%">

                            </div>

                        </div>

                    </div>

                </div>

            </section>

            <!-- TABEL LAPORAN -->

            <section class="panel parking-panel">

                <div class="table-header">

                    <div>

                        <h2>Laporan Transaksi Parkir</h2>

                        <p>

                            Gabungan data parkir, kendaraan,
                            tarif per menit, dan pembayaran.

                        </p>

                    </div>

                    <span class="report-total">

                        Total: <?= rupiah($totalPendapatan) ?>

                    </span>

                </div>

                <div class="table-scroll">

                    <table class="report-table">

                        <thead>

                            <tr>

                                <th>No.</th>
                                <th>ID Parkir</th>
                                <th>ID Kendaraan</th>
                                <th>No. Plat</th>
                                <th>Jenis</th>
                                <th>Durasi</th>
                                <th>Tarif/Menit*</th>
                                <th>Total Bayar</th>
                                <th>Metode</th>
                                <th>Tanggal</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php $no = 1; ?>

                            <?php foreach ($daftarPembayaran as $b): ?>

                                <?php

                                $p = $mapParkir[
                                    $b->ID_parkir
                                ] ?? null;

                                $k = $mapKendaraan[
                                    $p->ID_kendaraan ?? ''
                                ] ?? null;

                                $jenis =
                                    $k->Jenis_kendaraan ?? '-';

                                $metode = strtolower(
                                    $b->Metode_pembayaran
                                );

                                ?>

                                <tr>

                                    <td><?= $no++ ?></td>

                                    <td class="ticket-id">

                                        <?= e($b->ID_parkir) ?>

                                    </td>

                                    <td>

                                        <?= e($k->ID_kendaraan ?? '-') ?>

                                    </td>

                                    <td class="plat-number">

                                        <?= e($k->No_plat ?? '-') ?>

                                    </td>

                                    <td>

                                        <span class="jenis-badge jenis-<?= e(strtolower($jenis)) ?>">

                                            <?= e($jenis) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= (int) ($p->durasi ?? 0) ?>

                                        menit

                                    </td>

                                    <td>

                                        <?= isset($tarif[$jenis])
                                            ? rupiah($tarif[$jenis])
                                            : '-' ?>

                                    </td>

                                    <td class="payment-amount">

                                        <?= rupiah($b->Total_biaya) ?>

                                    </td>

                                    <td>

                                        <span class="payment-method method-<?= e($metode) ?>">

                                            <?= e($b->Metode_pembayaran) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= e(waktuWIB($b->Tanggal_bayar)) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (empty($daftarPembayaran)): ?>

                                <tr>

                                    <td colspan="10"
                                        class="empty-state">

                                        <span class="material-symbols-outlined">
                                            receipt_long
                                        </span>

                                        Tidak ada transaksi
                                        pada periode ini.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                        <tfoot>

                            <tr>

                                <td colspan="7">

                                    TOTAL PENDAPATAN

                                </td>

                                <td colspan="3">

                                    <?= rupiah($totalPendapatan) ?>

                                </td>

                            </tr>

                        </tfoot>

                    </table>

                </div>

                <div class="table-footer">

                    <span>

                        <?= $totalTransaksi ?>
                        transaksi •
                        Periode <?= e($periode) ?>

                    </span>

                </div>

                <p style="padding: 12px; font-size: 11px">

                    *Tarif yang ditampilkan adalah tarif sistem saat ini.
                    Total bayar mengikuti nominal pembayaran yang
                    tersimpan di database.

                </p>

            </section>

            <!-- TOMBOL SIMPAN DAN CETAK -->

            <div class="report-actions">

                <form method="POST"
                      action="laporan.php?jenis=<?= urlencode($jenisLaporan) ?>&amp;tanggal=<?= urlencode($tanggal) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <button type="submit"
                            class="button button-outline"
                            <?= empty($daftarPembayaran)
                                ? 'disabled'
                                : '' ?>>

                        <span class="material-symbols-outlined">
                            save
                        </span>

                        Simpan Laporan

                    </button>

                </form>

                <button type="button"
                        class="button button-primary"
                        onclick="window.print()">

                    <span class="material-symbols-outlined">
                        print
                    </span>

                    Cetak Laporan

                </button>

            </div>

            <!-- TANDA TANGAN LAPORAN CETAK -->

            <div class="report-print-footer">

                <p>

                    Ponorogo,
                    <?= date('d/m/Y') ?>

                </p>

                <p>Petugas Parkir</p>

                <div style="height: 65px"></div>

                <strong>

                    <?= e($namaPetugas) ?>

                </strong>

            </div>

        </main>

    </div>

</div>

</body>

</html>
