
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
        ->format('d/m/Y H:i') . ' WIB';

}

$tarif = [
    'Motor' => 100,
    'Mobil' => 200,
    'Truk' => 300
];

$error = '';

$sukses = $_SESSION['flash_pembayaran'] ?? '';

unset($_SESSION['flash_pembayaran']);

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

/* PROSES PEMBAYARAN */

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

        $metode = $_POST['metode'] ?? '';

        if (!in_array(
            $metode,
            ['Tunai', 'QRIS'],
            true
        )) {

            throw new Exception(
                'Metode pembayaran tidak valid.'
            );

        }

        /* CEK TRANSAKSI PARKIR */

        $hasil = ambilData('parkir', [

            'ID_parkir' => $idParkir,

            'Waktu_keluar' => ['$ne' => null]

        ]);

        $parkir = $hasil[0] ?? null;

        if (!$parkir) {

            throw new Exception(
                'Transaksi parkir belum selesai atau tidak ditemukan.'
            );

        }

        /* CEK PEMBAYARAN DUPLIKAT */

        $sudahBayar = ambilData('pembayaran', [

            'ID_parkir' => $idParkir

        ]);

        if (!empty($sudahBayar)) {

            throw new Exception(
                'Transaksi ini sudah dibayar.'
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

        $durasi = (int) $parkir->durasi;

        if ($durasi < 1) {

            throw new Exception(
                'Durasi parkir tidak valid.'
            );

        }

        $total = $durasi * $tarif[$jenis];

        $kembalian = 0;

        /* VALIDASI PEMBAYARAN TUNAI */

        if ($metode === 'Tunai') {

            $uang = filter_var(
                $_POST['uang_diterima'] ?? '',
                FILTER_VALIDATE_INT
            );

            if ($uang === false || $uang < $total) {

                throw new Exception(
                    'Uang diterima kurang dari total tagihan.'
                );

            }

            $kembalian = $uang - $total;

        }

        /* SIMPAN PEMBAYARAN */

        $id = getNextId('pembayaran');

        $idPembayaran = sprintf(
            'BY%03d',
            $id
        );

        $bulk = new MongoDB\Driver\BulkWrite();

        $bulk->insert([

            '_id' => $id,

            'ID_pembayaran' => $idPembayaran,

            'ID_parkir' => $idParkir,

            'Tanggal_bayar' =>
                new MongoDB\BSON\UTCDateTime(
                    (int) floor(microtime(true) * 1000)
                ),

            'Total_biaya' => $total,

            'Metode_pembayaran' => $metode

        ]);

        $manager->executeBulkWrite(
            $database . '.pembayaran',
            $bulk
        );

        $_SESSION['flash_pembayaran'] =
            'Pembayaran ' .
            $idPembayaran .
            ' berhasil disimpan.';

        if ($metode === 'Tunai') {

            $_SESSION['flash_pembayaran'] .=
                ' Kembalian: ' . rupiah($kembalian);

        }

        header(
            'Location: pembayaran.php?bukti=' .
            urlencode($idPembayaran)
        );

        exit;

    } catch (MongoDB\Driver\Exception\Exception $ex) {

        error_log($ex->getMessage());

        $error =
            'Gagal menyimpan pembayaran. Pastikan transaksi belum dibayar.';

    } catch (Exception $ex) {

        $error = $ex->getMessage();

    }

}

/* DATA PARKIR */

$mapParkir = [];

foreach (ambilData('parkir') as $p) {

    $mapParkir[$p->ID_parkir] = $p;

}

/* RIWAYAT PEMBAYARAN */

$riwayatPembayaran = ambilData(

    'pembayaran',

    [],

    ['sort' => ['_id' => 1]]

);

$parkirTerbayar = [];

$totalPendapatan = 0;

$totalTunai = 0;

$totalQRIS = 0;

$jumlahTunai = 0;

$jumlahQRIS = 0;

foreach ($riwayatPembayaran as $b) {

    $parkirTerbayar[$b->ID_parkir] = true;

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

/* TAGIHAN BELUM DIBAYAR */

$belumBayar = [];

foreach ($mapParkir as $p) {

    if (empty($p->Waktu_keluar)) {
        continue;
    }

    if (isset($parkirTerbayar[$p->ID_parkir])) {
        continue;
    }

    $k = $mapKendaraan[
        $p->ID_kendaraan
    ] ?? null;

    if (!$k || !isset($tarif[$k->Jenis_kendaraan])) {
        continue;
    }

    if ((int) $p->durasi < 1) {
        continue;
    }

    $belumBayar[] = [

        'id' => $p->ID_parkir,

        'plat' => $k->No_plat,

        'jenis' => $k->Jenis_kendaraan,

        'pelanggan' => $mapPelanggan[
            $k->ID_pelanggan
        ] ?? '-',

        'durasi' => (int) $p->durasi,

        'total' => (int) $p->durasi *
            $tarif[$k->Jenis_kendaraan]

    ];

}

/* BUKTI PEMBAYARAN */

$bukti = null;

if (!empty($_GET['bukti'])) {

    $hasil = ambilData('pembayaran', [

        'ID_pembayaran' => $_GET['bukti']

    ]);

    $bukti = $hasil[0] ?? null;

}

$parkirBukti = $bukti
    ? ($mapParkir[$bukti->ID_parkir] ?? null)
    : null;

$kendaraanBukti = $parkirBukti
    ? ($mapKendaraan[$parkirBukti->ID_kendaraan] ?? null)
    : null;

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Data Pembayaran — SiParkir</title>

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

                <h1>Data Pembayaran</h1>

                <p>
                    <?= date('d/m/Y') ?> •
                    Riwayat transaksi pembayaran Tunai dan QRIS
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

            <!-- STATISTIK PEMBAYARAN -->

            <section class="payment-stats">

                <article class="stat-card">

                    <div class="stat-header">

                        <span>Total Pembayaran</span>

                        <div class="stat-icon brown">

                            <span class="material-symbols-outlined">
                                payments
                            </span>

                        </div>

                    </div>

                    <div class="stat-value">

                        <?= rupiah($totalPendapatan) ?>

                    </div>

                    <p>

                        <?= count($riwayatPembayaran) ?>
                        transaksi tercatat

                    </p>

                </article>

                <article class="stat-card">

                    <div class="stat-header">

                        <span>Pembayaran Tunai</span>

                        <div class="stat-icon green">

                            <span class="material-symbols-outlined">
                                account_balance_wallet
                            </span>

                        </div>

                    </div>

                    <div class="stat-value">

                        <?= rupiah($totalTunai) ?>

                    </div>

                    <p>

                        <?= $jumlahTunai ?>
                        transaksi tunai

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

                    <div class="stat-value text-teal">

                        <?= rupiah($totalQRIS) ?>

                    </div>

                    <p>

                        <?= $jumlahQRIS ?>
                        transaksi QRIS

                    </p>

                </article>

            </section>

            <!-- TAGIHAN BELUM DIBAYAR -->

            <section class="panel parking-panel">

                <div class="table-header">

                    <div>

                        <h2>Tagihan Belum Dibayar</h2>

                        <p>

                            Kendaraan sudah keluar dan
                            menunggu pembayaran.

                        </p>

                    </div>

                    <span class="unpaid-badge">

                        <?= count($belumBayar) ?>
                        tagihan

                    </span>

                </div>

                <div class="table-scroll">

                    <table>

                        <thead>

                            <tr>

                                <th>ID Parkir</th>
                                <th>No. Plat</th>
                                <th>Jenis</th>
                                <th>Pelanggan</th>
                                <th>Durasi</th>
                                <th>Total Tagihan</th>
                                <th>Pembayaran</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($belumBayar as $p): ?>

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

                                        <?= $p['durasi'] ?> menit

                                    </td>

                                    <td class="payment-amount">

                                        <?= rupiah($p['total']) ?>

                                    </td>

                                    <td>

                                        <form method="POST"
                                              action="pembayaran.php"
                                              class="payment-form"
                                              data-total="<?= $p['total'] ?>"
                                              onsubmit="return konfirmasiBayar(this)">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($_SESSION['csrf_token']) ?>">

                                            <input type="hidden"
                                                   name="id_parkir"
                                                   value="<?= e($p['id']) ?>">

                                            <select name="metode"
                                                    onchange="ubahMetode(this.form)"
                                                    required>

                                                <option value="Tunai">
                                                    Tunai
                                                </option>

                                                <option value="QRIS">
                                                    QRIS
                                                </option>

                                            </select>

                                            <div class="cash-fields">

                                                <input type="number"
                                                       name="uang_diterima"
                                                       min="<?= $p['total'] ?>"
                                                       step="1"
                                                       placeholder="Uang diterima"
                                                       oninput="hitungKembalian(this.form)"
                                                       required>

                                                <div class="change-preview">

                                                    Kembalian: Rp 0

                                                </div>

                                            </div>

                                            <div class="qris-fields payment-notice"
                                                 hidden>

                                                Pastikan pembayaran QRIS
                                                sudah diterima sebelum
                                                dikonfirmasi.

                                            </div>

                                            <button type="submit"
                                                    class="button button-primary">

                                                <span class="material-symbols-outlined">
                                                    check_circle
                                                </span>

                                                Simpan Pembayaran

                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (empty($belumBayar)): ?>

                                <tr>

                                    <td colspan="7"
                                        class="empty-state">

                                        <span class="material-symbols-outlined">
                                            check_circle
                                        </span>

                                        Tidak ada tagihan menunggu pembayaran.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- RIWAYAT PEMBAYARAN -->

            <section class="panel parking-panel">

                <div class="table-header">

                    <div>

                        <h2>Riwayat Pembayaran</h2>

                        <p>

                            Urutan berdasarkan ID Pembayaran
                            (BY001 dan seterusnya).

                        </p>

                    </div>

                    <div class="table-tools">

                        <select id="filterMetode"
                                onchange="filterPembayaran()">

                            <option value="">
                                Semua
                            </option>

                            <option value="tunai">
                                Tunai
                            </option>

                            <option value="qris">
                                QRIS
                            </option>

                        </select>

                        <div class="search-box">

                            <span class="material-symbols-outlined">
                                search
                            </span>

                            <input type="search"
                                   id="cariPembayaran"
                                   placeholder="Cari transaksi..."
                                   oninput="filterPembayaran()">

                        </div>

                    </div>

                </div>

                <div class="table-scroll">

                    <table>

                        <thead>

                            <tr>

                                <th>ID Pembayaran</th>
                                <th>ID Parkir</th>
                                <th>No. Plat</th>
                                <th>Jenis</th>
                                <th>Durasi</th>
                                <th>Tanggal Bayar</th>
                                <th>Total Bayar</th>
                                <th>Metode</th>
                                <th>Aksi</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($riwayatPembayaran as $b): ?>

                                <?php

                                $p = $mapParkir[
                                    $b->ID_parkir
                                ] ?? null;

                                $k = $mapKendaraan[
                                    $p->ID_kendaraan ?? ''
                                ] ?? null;

                                $jenis = $k->Jenis_kendaraan ?? '-';

                                $metode = strtolower(
                                    $b->Metode_pembayaran
                                );

                                ?>

                                <tr class="payment-row"
                                    data-metode="<?= e($metode) ?>">

                                    <td class="ticket-id">

                                        <?= e($b->ID_pembayaran) ?>

                                    </td>

                                    <td>

                                        <?= e($b->ID_parkir) ?>

                                    </td>

                                    <td class="plat-number">

                                        <?= e($k->No_plat ?? '-') ?>

                                    </td>

                                    <td>

                                        <?= e($jenis) ?>

                                    </td>

                                    <td>

                                        <?= (int) ($p->durasi ?? 0) ?>
                                        menit

                                    </td>

                                    <td>

                                        <?= e(waktuWIB($b->Tanggal_bayar)) ?>

                                    </td>

                                    <td class="payment-amount">

                                        <?= rupiah($b->Total_biaya) ?>

                                    </td>

                                    <td>

                                        <span class="payment-method method-<?= e($metode) ?>">

                                            <span class="material-symbols-outlined">

                                                <?= $metode === 'qris'
                                                    ? 'qr_code_2'
                                                    : 'payments' ?>

                                            </span>

                                            <?= e($b->Metode_pembayaran) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <a href="?bukti=<?= urlencode($b->ID_pembayaran) ?>"
                                           class="action-link">

                                            Lihat Bukti

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <tr id="emptyPembayaran"
                                <?= count($riwayatPembayaran) > 0 ? 'hidden' : '' ?>>

                                <td colspan="9"
                                    class="empty-state">

                                    <span class="material-symbols-outlined">
                                        receipt_long
                                    </span>

                                    Pembayaran tidak ditemukan.

                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

                <div class="table-footer">

                    <span id="jumlahPembayaran">

                        <?= count($riwayatPembayaran) ?>
                        transaksi tercatat

                    </span>

                    <a href="laporan.php"
                       class="next-link">

                        Lanjut ke Data Laporan →

                    </a>

                </div>

            </section>

        </main>

    </div>

</div>

<!-- MODAL BUKTI PEMBAYARAN -->

<?php if ($bukti): ?>

    <div class="receipt-overlay">

        <div class="receipt-modal">

            <div class="panel-header">

                <h2>Bukti Pembayaran</h2>

                <button type="button"
                        class="close-modal"
                        onclick="window.location.href='pembayaran.php'">

                    <span class="material-symbols-outlined">
                        close
                    </span>

                </button>

            </div>

            <div class="ticket-paper"
                 id="receiptPaper">

                <div class="ticket-heading">

                    <span class="material-symbols-outlined">
                        check_circle
                    </span>

                    <h3>PEMBAYARAN PARKIR</h3>

                    <p>SiParkir UNIDA Gontor</p>

                </div>

                <div class="ticket-row">

                    <span>ID Pembayaran</span>

                    <strong class="ticket-code">

                        <?= e($bukti->ID_pembayaran) ?>

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>ID Parkir</span>

                    <strong>

                        <?= e($bukti->ID_parkir) ?>

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>Nomor Plat</span>

                    <strong>

                        <?= e($kendaraanBukti->No_plat ?? '-') ?>

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>Jenis Kendaraan</span>

                    <strong>

                        <?= e($kendaraanBukti->Jenis_kendaraan ?? '-') ?>

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>Durasi</span>

                    <strong>

                        <?= (int) ($parkirBukti->durasi ?? 0) ?>
                        menit

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>Total Bayar</span>

                    <strong class="payment-amount">

                        <?= rupiah($bukti->Total_biaya) ?>

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>Metode</span>

                    <strong>

                        <?= e($bukti->Metode_pembayaran) ?>

                    </strong>

                </div>

                <div class="ticket-row">

                    <span>Tanggal Bayar</span>

                    <strong>

                        <?= e(waktuWIB($bukti->Tanggal_bayar)) ?>

                    </strong>

                </div>

                <div class="ticket-note">

                    <strong style="color: #006A63">

                        PEMBAYARAN LUNAS

                    </strong>

                    <p style="margin-top: 12px">

                        Terima kasih telah menggunakan
                        layanan parkir UNIDA Gontor.

                    </p>

                </div>

            </div>

            <button type="button"
                    class="button button-secondary ticket-print"
                    onclick="cetakBukti()">

                <span class="material-symbols-outlined">
                    print
                </span>

                Cetak Bukti Pembayaran

            </button>

        </div>

    </div>

<?php endif; ?>

<script>

function rupiah(nilai) {

    return 'Rp ' + nilai.toLocaleString('id-ID');

}

/* UBAH METODE PEMBAYARAN */

function ubahMetode(form) {

    const tunai =
        form.elements.metode.value === 'Tunai';

    const input = form.elements.uang_diterima;

    form.querySelector('.cash-fields').hidden =
        !tunai;

    form.querySelector('.qris-fields').hidden =
        tunai;

    input.required = tunai;

    input.disabled = !tunai;

    if (!tunai) {

        input.value = '';

    }

    hitungKembalian(form);

}

/* HITUNG KEMBALIAN */

function hitungKembalian(form) {

    const total = Number(form.dataset.total);

    const uang = Number(
        form.elements.uang_diterima.value || 0
    );

    const preview = form.querySelector(
        '.change-preview'
    );

    if (uang < total) {

        preview.textContent =
            'Kekurangan: ' + rupiah(total - uang);

        preview.style.color = '#BA1A1A';

    } else {

        preview.textContent =
            'Kembalian: ' + rupiah(uang - total);

        preview.style.color = '#006A63';

    }

}

/* KONFIRMASI PEMBAYARAN */


/* KONFIRMASI PEMBAYARAN */

function konfirmasiBayar(form) {

    const metode = form.elements.metode.value;
    const total = Number(form.dataset.total);

    let pesan = '';

    if (metode === 'Tunai') {

        const uang = Number(
            form.elements.uang_diterima.value
        );

        if (uang < total) {

            Swal.fire({
                icon: 'error',
                title: 'Uang Tidak Cukup',
                text: 'Uang diterima masih kurang.',
                confirmButtonText: 'Mengerti',
                confirmButtonColor: '#903F00',
                background: '#FBF9F6'
            });

            return false;
        }

        pesan = 'Konfirmasi pembayaran tunai sebesar '
            + rupiah(total) + '?';

    } else {

        pesan = 'Apakah pembayaran QRIS sebesar '
            + rupiah(total)
            + ' sudah benar-benar diterima?';

    }

    Swal.fire({
        title: 'Konfirmasi Pembayaran',
        text: pesan,
        icon: 'question',

        showCancelButton: true,

        confirmButtonText: 'Ya, Simpan Pembayaran',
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


/* FILTER RIWAYAT */

function filterPembayaran() {

    const metode = document.getElementById(
        'filterMetode'
    ).value;

    const keyword = document.getElementById(
        'cariPembayaran'
    ).value.toLowerCase();

    let jumlah = 0;

    document.querySelectorAll('.payment-row')
        .forEach(row => {

            const cocokMetode =
                metode === '' ||
                row.dataset.metode === metode;

            const cocokKeyword =
                row.textContent.toLowerCase()
                    .includes(keyword);

            const tampil =
                cocokMetode && cocokKeyword;

            row.hidden = !tampil;

            if (tampil) jumlah++;

        });

    document.getElementById('emptyPembayaran')
        .hidden = jumlah !== 0;

    document.getElementById('jumlahPembayaran')
        .textContent =
            jumlah + ' transaksi ditampilkan';

}

/* CETAK BUKTI */

function cetakBukti() {

    document.body.classList.add(
        'print-receipt'
    );

    window.print();

}

window.addEventListener('afterprint', function() {

    document.body.classList.remove(
        'print-receipt'
    );

});

</script>

</body>

</html>
