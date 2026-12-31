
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

function waktuWIB($waktu) {

    if (!$waktu instanceof MongoDB\BSON\UTCDateTime) {
        return '-';
    }

    return $waktu->toDateTime()
        ->setTimezone(new DateTimeZone('Asia/Jakarta'))
        ->format('d/m/Y H:i') . ' WIB';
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

$namaPetugas = $_SESSION['Nama_petugas'] ?? 'Petugas';

$idPetugas = $_SESSION['ID_petugas'];

$error = '';

$sukses = $_SESSION['flash_masuk'] ?? '';

unset($_SESSION['flash_masuk']);

/* DATA KENDARAAN */

$daftarKendaraan = ambilData(
    'kendaraan',
    [],
    ['sort' => ['_id' => 1]]
);

$mapKendaraan = [];

foreach ($daftarKendaraan as $k) {

    $mapKendaraan[$k->ID_kendaraan] = $k;

}

/* DATA PELANGGAN */

$mapPelanggan = [];

foreach (ambilData('pelanggan') as $p) {

    $mapPelanggan[$p->ID_pelanggan] =
        $p->Nama_pelanggan;

}

/* DATA PETUGAS */

$mapPetugas = [];

foreach (ambilData('petugas') as $p) {

    $mapPetugas[$p->ID_petugas] =
        $p->Nama_petugas;

}

/* KENDARAAN AKTIF */

$parkirAktif = ambilData('parkir', [
    'Waktu_keluar' => null
]);

$kendaraanAktif = [];

$terisi = [
    'Motor' => 0,
    'Mobil' => 0,
    'Truk' => 0
];

foreach ($parkirAktif as $p) {

    $kendaraanAktif[$p->ID_kendaraan] = true;

    $jenis = $mapKendaraan[
        $p->ID_kendaraan
    ]->Jenis_kendaraan ?? '';

    if (isset($terisi[$jenis])) {
        $terisi[$jenis]++;
    }

}

/* PROSES CHECK-IN */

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

        $idKendaraan = $_POST['id_kendaraan'] ?? '';

        $kendaraan = $mapKendaraan[$idKendaraan] ?? null;

        if (!$kendaraan) {

            throw new Exception(
                'Silakan pilih kendaraan terdaftar.'
            );

        }

        if (isset($kendaraanAktif[$idKendaraan])) {

            throw new Exception(
                'Kendaraan masih berada di area parkir.'
            );

        }

        $jenis = $kendaraan->Jenis_kendaraan;

        if (!isset($kapasitas[$jenis])) {

            throw new Exception(
                'Jenis kendaraan tidak valid.'
            );

        }

        if ($terisi[$jenis] >= $kapasitas[$jenis]) {

            throw new Exception(
                'Slot parkir untuk jenis kendaraan ini sudah penuh.'
            );

        }

        $id = getNextId('parkir');

        $idParkir = sprintf('PK%03d', $id);

        $waktuMasuk = new MongoDB\BSON\UTCDateTime(
            (int) floor(microtime(true) * 1000)
        );

        $bulk = new MongoDB\Driver\BulkWrite();

        $bulk->insert([

            '_id' => $id,

            'ID_parkir' => $idParkir,

            'ID_kendaraan' => $idKendaraan,

            'ID_petugas' => $idPetugas,

            'Waktu_masuk' => $waktuMasuk,

            'Waktu_keluar' => null,

            'durasi' => null

        ]);

        $manager->executeBulkWrite(
            $database . '.parkir',
            $bulk
        );

        $_SESSION['flash_masuk'] =
            'Kendaraan berhasil dicatat. Tiket ' .
            $idParkir . ' siap dicetak.';

        header(
            'Location: kendaraan_masuk.php?tiket=' .
            urlencode($idParkir)
        );

        exit;

    } catch (MongoDB\Driver\Exception\Exception $ex) {

        error_log($ex->getMessage());

        $error = 'Gagal menyimpan transaksi parkir.';

    } catch (Exception $ex) {

        $error = $ex->getMessage();

    }

}

/* KENDARAAN YANG BISA MASUK */

$kendaraanTersedia = [];

foreach ($daftarKendaraan as $k) {

    if (!isset($kendaraanAktif[$k->ID_kendaraan])) {

        $kendaraanTersedia[] = $k;

    }

}

/* PREVIEW ID BERIKUTNYA */

$counter = ambilData('counters', [
    '_id' => 'parkir'
]);

$idBerikutnya = sprintf(
    'PK%03d',
    ($counter[0]->seq ?? 0) + 1
);

/* TIKET PARKIR */

$tiket = null;

if (!empty($_GET['tiket'])) {

    $hasil = ambilData('parkir', [
        'ID_parkir' => $_GET['tiket']
    ]);

    $tiket = $hasil[0] ?? null;

}

$kendaraanTiket = $tiket
    ? ($mapKendaraan[$tiket->ID_kendaraan] ?? null)
    : null;

$jenisTiket = $kendaraanTiket->Jenis_kendaraan ?? '-';

$pelangganTiket = $mapPelanggan[
    $kendaraanTiket->ID_pelanggan ?? ''
] ?? '-';

$petugasTiket = $mapPetugas[
    $tiket->ID_petugas ?? ''
] ?? '-';

/* 5 TRANSAKSI MASUK TERBARU */

$terbaru = ambilData(

    'parkir',

    [],

    [
        'sort' => ['Waktu_masuk' => -1],
        'limit' => 5
    ]

);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Kendaraan Masuk — SiParkir</title>

    <link rel="stylesheet"
          href="assets/css/operasional.css">

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">

</head>

<body>

<div class="app-layout">

    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="workspace">

        <header class="topbar">

            <div>

                <h1>Kendaraan Masuk</h1>

                <p>
                    <?= date('d/m/Y') ?> •
                    Catat kendaraan dan terbitkan tiket parkir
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

            <div class="checkin-grid">

                <!-- FORM KENDARAAN MASUK -->

                <section class="panel">

                    <h2>Input Data Kendaraan</h2>

                    <p class="section-description">

                        Sistem memeriksa ketersediaan slot
                        sebelum menyimpan transaksi dan
                        membuat tiket parkir.

                    </p>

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

                    <strong>
                        Jenis & Tarif Kendaraan (Per Menit)
                    </strong>

                    <div class="checkin-types">

                        <?php foreach ($kapasitas as $jenis => $maksimal): ?>

                            <div class="type-option"
                                 data-jenis="<?= e($jenis) ?>"
                                 onclick="pilihJenis('<?= e($jenis) ?>')">

                                <span class="material-symbols-outlined">

                                    <?= e($ikonJenis[$jenis]) ?>

                                </span>

                                <span class="slot-label">

                                    <?= max(
                                        0,
                                        $maksimal - $terisi[$jenis]
                                    ) ?> slot tersedia

                                </span>

                                <h3><?= e($jenis) ?></h3>

                                <p>
                                    Rp <?= $tarif[$jenis] ?>/menit
                                </p>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <form method="POST"
                          action="kendaraan_masuk.php">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="field-group">

                            <label for="id_kendaraan">
                                ID Kendaraan
                            </label>

                            <select name="id_kendaraan"
                                    id="id_kendaraan"
                                    onchange="isiKendaraan()"
                                    required>

                                <option value="">
                                    Pilih kendaraan
                                </option>

                                <?php foreach ($kendaraanTersedia as $k): ?>

                                    <option
                                        value="<?= e($k->ID_kendaraan) ?>"

                                        data-plat="<?= e($k->No_plat) ?>"

                                        data-jenis="<?= e($k->Jenis_kendaraan) ?>"

                                        data-pelanggan="<?= e(
                                            $mapPelanggan[
                                                $k->ID_pelanggan
                                            ] ?? '-'
                                        ) ?>">

                                        <?= e($k->ID_kendaraan) ?>
                                        —
                                        <?= e($k->No_plat) ?>
                                        (<?= e($k->Jenis_kendaraan) ?>)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <p class="field-hint">

                                Kendaraan belum terdaftar?

                                <a href="kendaraan.php"
                                   class="next-link">

                                    Tambah kendaraan

                                </a>

                            </p>

                        </div>

                        <div class="field-group">

                            <label>
                                Nomor Plat Kendaraan
                            </label>

                            <input type="text"
                                   id="nomorPlat"
                                   placeholder="Otomatis dari data kendaraan"
                                   readonly>

                        </div>

                        <div class="field-group">

                            <label>Pelanggan</label>

                            <input type="text"
                                   id="namaPelanggan"
                                   placeholder="Otomatis dari data pelanggan"
                                   readonly>

                        </div>

                        <div class="form-two-columns">

                            <div class="field-group">

                                <label>Waktu Masuk</label>

                                <input type="text"
                                       id="waktuMasuk"
                                       readonly>

                            </div>

                            <div class="field-group">

                                <label>Petugas Pos</label>

                                <input type="text"
                                       value="<?= e($namaPetugas) ?>"
                                       readonly>

                            </div>

                        </div>

                        <div class="field-group">

                            <label>ID Parkir Berikutnya</label>

                            <input type="text"
                                   value="<?= e($idBerikutnya) ?>"
                                   readonly>

                            <p class="field-hint">

                                ID final dibuat otomatis
                                ketika transaksi disimpan.

                            </p>

                        </div>

                        <div class="form-actions">

                            <button type="button"
                                    class="button button-outline"
                                    onclick="resetForm()">

                                Reset

                            </button>

                            <button type="submit"
                                    class="button button-primary">

                                <span class="material-symbols-outlined">
                                    confirmation_number
                                </span>

                                Simpan & Buat Tiket

                            </button>

                        </div>

                    </form>

                </section>

                <!-- PREVIEW TIKET -->

                <section class="panel">

                    <div class="panel-header">

                        <h2>Pratinjau Tiket Parkir</h2>

                        <?php if ($tiket): ?>

                            <span class="badge available">
                                Siap Cetak
                            </span>

                        <?php endif; ?>

                    </div>

                    <div class="ticket-paper"
                         id="ticketPaper">

                        <div class="ticket-heading">

                            <span class="material-symbols-outlined">
                                local_parking
                            </span>

                            <h3>SIPARKIR UNIDA GONTOR</h3>

                            <p>Tiket Masuk Area Parkir</p>

                        </div>

                        <?php if ($tiket): ?>

                            <div class="ticket-row">

                                <span>ID Parkir</span>

                                <strong class="ticket-code">

                                    <?= e($tiket->ID_parkir) ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Nomor Plat</span>

                                <strong>

                                    <?= e($kendaraanTiket->No_plat ?? '-') ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Jenis & Tarif</span>

                                <strong>

                                    <?= e($jenisTiket) ?>

                                    (Rp <?= $tarif[$jenisTiket] ?? 0 ?>/menit)

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Pelanggan</span>

                                <strong>

                                    <?= e($pelangganTiket) ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Waktu Masuk</span>

                                <strong>

                                    <?= e(waktuWIB($tiket->Waktu_masuk)) ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Petugas</span>

                                <strong>

                                    <?= e($petugasTiket) ?>

                                </strong>

                            </div>

                            <div class="ticket-note">

                                Simpan ID Parkir ini untuk
                                proses kendaraan keluar.

                                <br>

                                Pembayaran Tunai / QRIS.

                                <br><br>

                                Terima kasih.

                            </div>

                        <?php else: ?>

                            <div class="checkin-empty">

                                <span class="material-symbols-outlined">
                                    confirmation_number
                                </span>

                                Tiket akan muncul setelah
                                kendaraan berhasil dicatat.

                            </div>

                        <?php endif; ?>

                    </div>

                    <button type="button"
                            class="button button-secondary ticket-print"
                            onclick="cetakTiket()"
                            <?= !$tiket ? 'disabled' : '' ?>>

                        <span class="material-symbols-outlined">
                            print
                        </span>

                        Cetak Tiket Parkir

                    </button>

                </section>

            </div>

            <!-- TRANSAKSI TERBARU -->

            <section class="panel parking-panel">

                <div class="table-header">

                    <div>

                        <h2>Kendaraan Masuk Terbaru</h2>

                        <p>
                            Daftar transaksi kendaraan masuk terakhir.
                        </p>

                    </div>

                    <span class="mode-badge">

                        <?= count($terbaru) ?> entri terbaru

                    </span>

                </div>

                <div class="table-scroll">

                    <table>

                        <thead>

                            <tr>

                                <th>ID Parkir</th>
                                <th>Nomor Plat</th>
                                <th>Jenis</th>
                                <th>Pelanggan</th>
                                <th>Waktu Masuk</th>
                                <th>Petugas</th>
                                <th>Status</th>
                                <th>Aksi</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($terbaru as $p): ?>

                                <?php

                                $k = $mapKendaraan[
                                    $p->ID_kendaraan
                                ] ?? null;

                                $jenis = $k->Jenis_kendaraan ?? '-';

                                $pemilik = $mapPelanggan[
                                    $k->ID_pelanggan ?? ''
                                ] ?? '-';

                                $petugas = $mapPetugas[
                                    $p->ID_petugas
                                ] ?? '-';

                                $aktif = empty($p->Waktu_keluar);

                                ?>

                                <tr>

                                    <td class="ticket-id">

                                        <?= e($p->ID_parkir) ?>

                                    </td>

                                    <td class="plat-number">

                                        <?= e($k->No_plat ?? '-') ?>

                                    </td>

                                    <td>

                                        <span class="jenis-badge jenis-<?= e(strtolower($jenis)) ?>">

                                            <?= e($jenis) ?>

                                        </span>

                                    </td>

                                    <td><?= e($pemilik) ?></td>

                                    <td>

                                        <?= e(waktuWIB($p->Waktu_masuk)) ?>

                                    </td>

                                    <td><?= e($petugas) ?></td>

                                    <td>

                                        <span class="badge <?= $aktif ? 'available' : 'warning' ?>">

                                            <?= $aktif
                                                ? 'Sedang Parkir'
                                                : 'Sudah Keluar' ?>

                                        </span>

                                    </td>

                                    <td>

                                        <a class="action-link"
                                           href="?tiket=<?= urlencode($p->ID_parkir) ?>">

                                            Lihat Tiket

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (empty($terbaru)): ?>

                                <tr>

                                    <td colspan="8"
                                        class="empty-state">

                                        Belum ada transaksi parkir.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="table-footer">

                    <span>
                        Menampilkan maksimal 5 transaksi terbaru
                    </span>

                    <a href="dashboard.php"
                       class="next-link">

                        Kembali ke Dashboard →

                    </a>

                </div>

            </section>

        </main>

    </div>

</div>

<script>

/* JAM OTOMATIS WIB */

function updateJam() {

    const waktu = new Date();

    document.getElementById('waktuMasuk').value =
        waktu.toLocaleTimeString('id-ID', {

            timeZone: 'Asia/Jakarta',

            hour: '2-digit',

            minute: '2-digit',

            second: '2-digit'

        }) + ' WIB';

}

updateJam();

setInterval(updateJam, 1000);

/* DATA KENDARAAN OTOMATIS */

function isiKendaraan() {

    const select = document.getElementById(
        'id_kendaraan'
    );

    const pilihan = select.options[
        select.selectedIndex
    ];

    document.getElementById('nomorPlat').value =
        pilihan.dataset.plat || '';

    document.getElementById('namaPelanggan').value =
        pilihan.dataset.pelanggan || '';

    document.querySelectorAll('.type-option')
        .forEach(card => {

            card.classList.toggle(

                'selected',

                card.dataset.jenis ===
                    pilihan.dataset.jenis

            );

        });

}

/* FILTER BERDASARKAN JENIS */

function pilihJenis(jenis) {

    const select = document.getElementById(
        'id_kendaraan'
    );

    select.value = '';

    Array.from(select.options).forEach(option => {

        const tampil =
            option.value === '' ||
            option.dataset.jenis === jenis;

        option.hidden = !tampil;
        option.disabled = !tampil;

    });

    isiKendaraan();

    document.querySelectorAll('.type-option')
        .forEach(card => {

            card.classList.toggle(
                'selected',
                card.dataset.jenis === jenis
            );

        });

}

/* RESET FORM */

function resetForm() {

    const select = document.getElementById(
        'id_kendaraan'
    );

    Array.from(select.options).forEach(option => {

        option.hidden = false;
        option.disabled = false;

    });

    select.value = '';

    isiKendaraan();

}

/* CETAK TIKET */

function cetakTiket() {

    document.body.classList.add('print-ticket');

    window.print();

}

window.addEventListener('afterprint', function() {

    document.body.classList.remove('print-ticket');

});

</script>

</body>

</html>
