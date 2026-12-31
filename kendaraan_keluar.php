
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
    return 'Rp ' . number_format($nilai, 0, ',', '.');
}

function waktuWIB($waktu) {

    if (!$waktu instanceof MongoDB\BSON\UTCDateTime) {
        return '-';
    }

    return $waktu->toDateTime()
        ->setTimezone(new DateTimeZone('Asia/Jakarta'))
        ->format('d/m/Y H:i') . ' WIB';
}

$tarif = [
    'Motor' => 100,
    'Mobil' => 200,
    'Truk' => 300
];

$error = '';

$sukses = $_SESSION['flash_keluar'] ?? '';

unset($_SESSION['flash_keluar']);

/* DATA KENDARAAN */

$mapKendaraan = [];

foreach (ambilData('kendaraan') as $k) {

    $mapKendaraan[$k->ID_kendaraan] = $k;

}

/* DATA PELANGGAN */

$mapPelanggan = [];

foreach (ambilData('pelanggan') as $p) {

    $mapPelanggan[$p->ID_pelanggan] =
        $p->Nama_pelanggan;

}

/* PROSES KENDARAAN KELUAR */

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

        $idParkir = $_POST['id_parkir'] ?? '';

        $hasil = ambilData('parkir', [

            'ID_parkir' => $idParkir,

            'Waktu_keluar' => null

        ]);

        $parkir = $hasil[0] ?? null;

        if (!$parkir) {

            throw new Exception(
                'Transaksi parkir aktif tidak ditemukan.'
            );

        }

        $kendaraan = $mapKendaraan[
            $parkir->ID_kendaraan
        ] ?? null;

        if (!$kendaraan) {

            throw new Exception(
                'Data kendaraan tidak ditemukan.'
            );

        }

        $jenis = $kendaraan->Jenis_kendaraan;

        if (!isset($tarif[$jenis])) {

            throw new Exception(
                'Tarif kendaraan tidak ditemukan.'
            );

        }

        /* HITUNG DURASI */

        $masuk = $parkir->Waktu_masuk
            ->toDateTime()
            ->getTimestamp();

        $keluar = time();

        $durasi = max(
            1,
            (int) ceil(($keluar - $masuk) / 60)
        );

        $total = $durasi * $tarif[$jenis];

        /* UPDATE MONGODB */

        $bulk = new MongoDB\Driver\BulkWrite();

        $bulk->update(

            [
                'ID_parkir' => $idParkir,
                'Waktu_keluar' => null
            ],

            [
                '$set' => [

                    'Waktu_keluar' =>
                        new MongoDB\BSON\UTCDateTime(
                            $keluar * 1000
                        ),

                    'durasi' => $durasi

                ]
            ],

            [
                'multi' => false,
                'upsert' => false
            ]

        );

        $result = $manager->executeBulkWrite(

            $database . '.parkir',

            $bulk

        );

        if ($result->getModifiedCount() !== 1) {

            throw new Exception(
                'Transaksi sudah diproses sebelumnya.'
            );

        }

        $_SESSION['flash_keluar'] =
            'Kendaraan berhasil dicatat keluar. Total tagihan: '
            . rupiah($total);

        header(
            'Location: kendaraan_keluar.php?selesai='
            . urlencode($idParkir)
        );

        exit;

    } catch (MongoDB\Driver\Exception\Exception $ex) {

        error_log($ex->getMessage());

        $error = 'Gagal memperbarui transaksi parkir.';

    } catch (Exception $ex) {

        $error = $ex->getMessage();

    }

}

/* DAFTAR PARKIR AKTIF */

$parkirAktif = ambilData(

    'parkir',

    ['Waktu_keluar' => null],

    ['sort' => ['Waktu_masuk' => -1]]

);

$dataAktif = [];

foreach ($parkirAktif as $p) {

    $k = $mapKendaraan[
        $p->ID_kendaraan
    ] ?? null;

    if (!$k) {
        continue;
    }

    $jenis = $k->Jenis_kendaraan;

    if (!isset($tarif[$jenis])) {
        continue;
    }

    $masuk = $p->Waktu_masuk
        ->toDateTime()
        ->getTimestamp();

    $dataAktif[] = [

        'id' => $p->ID_parkir,

        'plat' => $k->No_plat,

        'jenis' => $jenis,

        'pelanggan' => $mapPelanggan[
            $k->ID_pelanggan
        ] ?? '-',

        'masuk' => $masuk,

        'waktu_masuk' => waktuWIB(
            $p->Waktu_masuk
        ),

        'tarif' => $tarif[$jenis]

    ];

}

/* TRANSAKSI YANG BARU SELESAI */

$selesai = null;

$kendaraanSelesai = null;

$totalSelesai = 0;

$sudahBayar = false;

if (!empty($_GET['selesai'])) {

    $hasil = ambilData('parkir', [

        'ID_parkir' => $_GET['selesai'],

        'Waktu_keluar' => ['$ne' => null]

    ]);

    $selesai = $hasil[0] ?? null;

    if ($selesai) {

        $kendaraanSelesai = $mapKendaraan[
            $selesai->ID_kendaraan
        ] ?? null;

        $jenisSelesai =
            $kendaraanSelesai->Jenis_kendaraan ?? '';

        $totalSelesai =
            (int) $selesai->durasi *
            ($tarif[$jenisSelesai] ?? 0);

        $pembayaran = ambilData('pembayaran', [

            'ID_parkir' => $selesai->ID_parkir

        ]);

        $sudahBayar = !empty($pembayaran);

    }

}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Kendaraan Keluar — SiParkir</title>

    <link rel="stylesheet"
          href="assets/css/operasional.css">

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

<div class="app-layout">

    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="workspace">

        <header class="topbar">

            <div>

                <h1>Kendaraan Keluar</h1>

                <p>
                    <?= date('d/m/Y') ?> •
                    Hitung durasi parkir dan total tagihan
                </p>

            </div>

            <div class="header-actions">

                <a href="pembayaran.php"
                   class="button button-secondary">

                    <span class="material-symbols-outlined">
                        payments
                    </span>

                    Data Pembayaran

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

            <div class="checkout-grid">

                <!-- FORM KENDARAAN KELUAR -->

                <section class="panel">

                    <h2>Detail Parkir & Tagihan</h2>

                    <p class="section-description">

                        Pilih ID Parkir aktif untuk
                        mencatat waktu keluar dan
                        menghitung total biaya otomatis.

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

                    <form method="POST"
                          action="kendaraan_keluar.php"
                          onsubmit="return konfirmasiKeluar(this)">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($_SESSION['csrf_token']) ?>">

                        <div class="field-group">

                            <label for="cariParkir">
                                Cari Kendaraan
                            </label>

                            <input type="search"
                                   id="cariParkir"
                                   placeholder="Cari ID Parkir atau nomor plat..."
                                   oninput="filterParkir()">

                        </div>

                        <div class="field-group">

                            <label for="id_parkir">

                                Pilih ID Parkir Aktif

                            </label>

                            <select name="id_parkir"
                                    id="id_parkir"
                                    onchange="tampilkanDetail()"
                                    required>

                                <option value="">

                                    Pilih kendaraan aktif

                                </option>

                                <?php foreach ($dataAktif as $p): ?>

                                    <option value="<?= e($p['id']) ?>">

                                        <?= e($p['id']) ?>

                                        —

                                        <?= e($p['plat']) ?>

                                        (<?= e($p['jenis']) ?>)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- DETAIL PARKIR -->

                        <div class="checkout-details">

                            <div class="checkout-detail-row">

                                <span>ID Parkir</span>

                                <strong id="detailId">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Nomor Plat</span>

                                <strong id="detailPlat">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Jenis Kendaraan</span>

                                <strong id="detailJenis">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Pelanggan</span>

                                <strong id="detailPelanggan">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Waktu Masuk</span>

                                <strong id="detailMasuk">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Waktu Keluar</span>

                                <strong id="detailKeluar">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Durasi Parkir</span>

                                <strong id="detailDurasi">-</strong>

                            </div>

                            <div class="checkout-detail-row">

                                <span>Tarif per Menit</span>

                                <strong id="detailTarif">-</strong>

                            </div>

                        </div>

                        <!-- TOTAL TAGIHAN -->

                        <div class="checkout-total">

                            <p>Estimasi Total Bayar</p>

                            <strong id="totalBayar">

                                Rp 0

                            </strong>

                            <small id="rumusBayar">

                                Durasi × Tarif per menit

                            </small>

                        </div>

                        <button type="submit"
                                id="btnKeluar"
                                class="button button-primary checkout-submit"
                                disabled>

                            <span class="material-symbols-outlined">
                                check_circle
                            </span>

                            Konfirmasi Kendaraan Keluar

                        </button>

                    </form>

                </section>

                <!-- STATUS TRANSAKSI -->

                <section class="panel">

                    <div class="panel-header">

                        <h2>Status Transaksi</h2>

                        <?php if ($selesai): ?>

                            <span class="badge <?= $sudahBayar ? 'available' : 'warning' ?>">

                                <?= $sudahBayar
                                    ? 'Lunas'
                                    : 'Menunggu Bayar' ?>

                            </span>

                        <?php endif; ?>

                    </div>

                    <?php if ($selesai): ?>

                        <div class="checkout-status">

                            <div class="checkout-status-icon success">

                                <span class="material-symbols-outlined">
                                    check_circle
                                </span>

                            </div>

                            <h3>Checkout Berhasil</h3>

                            <p>

                                Waktu keluar dan durasi
                                telah tersimpan di database.

                            </p>

                        </div>

                        <div class="ticket-paper">

                            <div class="ticket-heading">

                                <h3>TAGIHAN PARKIR</h3>

                                <p>SiParkir UNIDA Gontor</p>

                            </div>

                            <div class="ticket-row">

                                <span>ID Parkir</span>

                                <strong class="ticket-code">

                                    <?= e($selesai->ID_parkir) ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Nomor Plat</span>

                                <strong>

                                    <?= e($kendaraanSelesai->No_plat ?? '-') ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Durasi</span>

                                <strong>

                                    <?= (int) $selesai->durasi ?> menit

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Waktu Keluar</span>

                                <strong>

                                    <?= e(waktuWIB($selesai->Waktu_keluar)) ?>

                                </strong>

                            </div>

                            <div class="ticket-row">

                                <span>Total Tagihan</span>

                                <strong class="price">

                                    <?= rupiah($totalSelesai) ?>

                                </strong>

                            </div>

                            <div class="ticket-note">

                                <?= $sudahBayar
                                    ? 'Pembayaran telah tercatat.'
                                    : 'Lanjutkan pembayaran menggunakan Tunai atau QRIS.' ?>

                            </div>

                        </div>

                        <a href="pembayaran.php"
                           class="button button-secondary checkout-payment-link">

                            <span class="material-symbols-outlined">
                                payments
                            </span>

                            <?= $sudahBayar
                                ? 'Lihat Data Pembayaran'
                                : 'Lanjut ke Pembayaran' ?>

                        </a>

                    <?php else: ?>

                        <div class="checkout-status">

                            <div class="checkout-status-icon">

                                <span class="material-symbols-outlined">
                                    pending_actions
                                </span>

                            </div>

                            <h3>Menunggu Transaksi</h3>

                            <p>

                                Pilih kendaraan aktif dan
                                konfirmasi kendaraan keluar
                                untuk menampilkan tagihan.

                            </p>

                        </div>

                        <div class="checkout-info">

                            <strong>Informasi Pembayaran</strong>

                            <br><br>

                            Pembayaran dapat dilakukan melalui
                            metode Tunai atau QRIS pada halaman
                            Data Pembayaran setelah checkout
                            berhasil.

                        </div>

                    <?php endif; ?>

                </section>

            </div>

            <!-- DAFTAR PARKIR AKTIF -->

            <section class="panel parking-panel">

                <div class="table-header">

                    <div>

                        <h2>Kendaraan Sedang Parkir</h2>

                        <p>

                            Pilih kendaraan untuk memproses keluar.

                        </p>

                    </div>

                    <span class="mode-badge">

                        <?= count($dataAktif) ?> kendaraan aktif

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
                                <th>Aksi</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($dataAktif as $p): ?>

                                <tr>

                                    <td class="ticket-id">

                                        <?= e($p['id']) ?>

                                    </td>

                                    <td class="plat-number">

                                        <?= e($p['plat']) ?>

                                    </td>

                                    <td>

                                        <span class="jenis-badge jenis-<?= e(strtolower($p['jenis'])) ?>">

                                            <?= e($p['jenis']) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= e($p['pelanggan']) ?>

                                    </td>

                                    <td>

                                        <?= e($p['waktu_masuk']) ?>

                                    </td>

                                    <td>

                                        <button type="button"
                                                class="action-link"
                                                style="border: none"
                                                data-id="<?= e($p['id']) ?>"
                                                onclick="pilihParkir(this.dataset.id)">

                                            Proses Keluar

                                        </button>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (empty($dataAktif)): ?>

                                <tr>

                                    <td colspan="6"
                                        class="empty-state">

                                        Tidak ada kendaraan aktif.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </main>

    </div>

</div>

<script>

const dataParkir = <?= json_encode(
    $dataAktif,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

function rupiah(nilai) {

    return 'Rp ' + nilai.toLocaleString('id-ID');

}

function tampilkanDetail() {

    const id = document.getElementById(
        'id_parkir'
    ).value;

    const parkir = dataParkir.find(
        p => p.id === id
    );

    const tombol = document.getElementById(
        'btnKeluar'
    );

    tombol.disabled = !parkir;

    if (!parkir) {

        [
            'detailId',
            'detailPlat',
            'detailJenis',
            'detailPelanggan',
            'detailMasuk',
            'detailKeluar',
            'detailDurasi',
            'detailTarif'
        ].forEach(id => {

            document.getElementById(id)
                .textContent = '-';

        });

        document.getElementById('totalBayar')
            .textContent = 'Rp 0';

        document.getElementById('rumusBayar')
            .textContent = 'Durasi × Tarif per menit';

        return;

    }

    const sekarang = Math.floor(
        Date.now() / 1000
    );

    const durasi = Math.max(

        1,

        Math.ceil(
            (sekarang - parkir.masuk) / 60
        )

    );

    const total = durasi * parkir.tarif;

    document.getElementById('detailId')
        .textContent = parkir.id;

    document.getElementById('detailPlat')
        .textContent = parkir.plat;

    document.getElementById('detailJenis')
        .textContent = parkir.jenis;

    document.getElementById('detailPelanggan')
        .textContent = parkir.pelanggan;

    document.getElementById('detailMasuk')
        .textContent = parkir.waktu_masuk;

    document.getElementById('detailKeluar')
        .textContent = new Date()
            .toLocaleTimeString('id-ID', {

                timeZone: 'Asia/Jakarta',

                hour: '2-digit',

                minute: '2-digit',

                second: '2-digit'

            }) + ' WIB';

    document.getElementById('detailDurasi')
        .textContent = durasi + ' menit';

    document.getElementById('detailTarif')
        .textContent = rupiah(parkir.tarif) + '/menit';

    document.getElementById('totalBayar')
        .textContent = rupiah(total);

    document.getElementById('rumusBayar')
        .textContent =
            durasi + ' menit × ' + rupiah(parkir.tarif);

}

function filterParkir() {

    const keyword = document.getElementById(
        'cariParkir'
    ).value.toLowerCase();

    const select = document.getElementById(
        'id_parkir'
    );

    Array.from(select.options).forEach(option => {

        const cocok =
            option.value === '' ||
            option.textContent.toLowerCase()
                .includes(keyword);

        option.hidden = !cocok;

        option.disabled = !cocok;

    });

    if (select.selectedOptions[0]?.disabled) {

        select.value = '';

    }

    tampilkanDetail();

}

function pilihParkir(id) {

    document.getElementById('cariParkir')
        .value = '';

    filterParkir();

    document.getElementById('id_parkir')
        .value = id;

    tampilkanDetail();

    window.scrollTo({

        top: 0,

        behavior: 'smooth'

    });

}

const idAwal = new URLSearchParams(
    window.location.search
).get('id_parkir');

if (idAwal && dataParkir.some(p => p.id === idAwal)) {

    pilihParkir(idAwal);

}

tampilkanDetail();

setInterval(tampilkanDetail, 1000);

/* KONFIRMASI KENDARAAN KELUAR */

function konfirmasiKeluar(form) {

    Swal.fire({
        title: 'Konfirmasi Kendaraan Keluar',
        text: 'Apakah Anda yakin ingin memproses kendaraan keluar?',
        icon: 'question',

        showCancelButton: true,

        confirmButtonText: 'Ya, Proses Keluar',
        cancelButtonText: 'Batal',

        confirmButtonColor: '#006A63',
        cancelButtonColor: '#903F00',

        background: '#FBF9F6',
        color: '#1B1C1A',

        reverseButtons: true,
        allowOutsideClick: false

    }).then((result) => {

        if (result.isConfirmed) {

            HTMLFormElement.prototype.submit.call(form);

        }

    });

    return false;
}

</script>

</body>

</html>
