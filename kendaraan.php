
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

$error = '';

$sukses = $_SESSION['flash_kendaraan'] ?? '';

unset($_SESSION['flash_kendaraan']);

/* PROSES CRUD */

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

        $aksi = $_POST['aksi'] ?? '';

        $bulk = new MongoDB\Driver\BulkWrite();

        if ($aksi === 'tambah' || $aksi === 'edit') {

            $plat = strtoupper(
                trim($_POST['no_plat'] ?? '')
            );

            $plat = preg_replace('/\s+/', ' ', $plat);

            $jenis = $_POST['jenis'] ?? '';

            $merk = trim($_POST['merk'] ?? '');

            $idPelanggan = $_POST['id_pelanggan'] ?? '';

            $idKendaraan = $_POST['id_kendaraan'] ?? '';

            /* VALIDASI */

            if (
                $plat === '' ||
                $merk === '' ||
                $idPelanggan === ''
            ) {

                throw new Exception(
                    'Semua data kendaraan wajib diisi.'
                );

            }

            if (!isset($tarif[$jenis])) {

                throw new Exception(
                    'Jenis kendaraan tidak valid.'
                );

            }

            $pemilik = ambilData('pelanggan', [
                'ID_pelanggan' => $idPelanggan
            ]);

            if (empty($pemilik)) {

                throw new Exception(
                    'Pelanggan tidak ditemukan.'
                );

            }

            /* CEK NOMOR PLAT DUPLIKAT */

            $filterPlat = [
                'No_plat' => $plat
            ];

            if ($aksi === 'edit') {

                $filterPlat['ID_kendaraan'] = [
                    '$ne' => $idKendaraan
                ];

            }

            $duplikat = ambilData(
                'kendaraan',
                $filterPlat
            );

            if (!empty($duplikat)) {

                throw new Exception(
                    'Nomor plat sudah terdaftar.'
                );

            }

            /* TAMBAH KENDARAAN */

            if ($aksi === 'tambah') {

                $id = getNextId('kendaraan');

                $bulk->insert([

                    '_id' => $id,

                    'ID_kendaraan' =>
                        sprintf('KD%03d', $id),

                    'No_plat' => $plat,

                    'Jenis_kendaraan' => $jenis,

                    'Merk_kendaraan' => $merk,

                    'ID_pelanggan' => $idPelanggan

                ]);

                $pesan =
                    'Kendaraan berhasil ditambahkan.';

            } else {

                /* EDIT KENDARAAN */

                $dataLama = ambilData('kendaraan', [
                    'ID_kendaraan' => $idKendaraan
                ]);

                if (empty($dataLama)) {

                    throw new Exception(
                        'Kendaraan tidak ditemukan.'
                    );

                }

                $riwayat = ambilData('parkir', [
                    'ID_kendaraan' => $idKendaraan
                ]);

                if (
                    !empty($riwayat) &&
                    $dataLama[0]->Jenis_kendaraan !== $jenis
                ) {

                    throw new Exception(
                        'Jenis kendaraan tidak dapat diubah karena sudah memiliki riwayat parkir.'
                    );

                }

                $bulk->update(

                    [
                        'ID_kendaraan' => $idKendaraan
                    ],

                    [
                        '$set' => [

                            'No_plat' => $plat,

                            'Jenis_kendaraan' => $jenis,

                            'Merk_kendaraan' => $merk,

                            'ID_pelanggan' => $idPelanggan

                        ]
                    ],

                    [
                        'multi' => false,
                        'upsert' => false
                    ]

                );

                $pesan =
                    'Data kendaraan berhasil diperbarui.';

            }

        } elseif ($aksi === 'hapus') {

            /* HAPUS KENDARAAN */

            $idKendaraan = $_POST['id_kendaraan'] ?? '';

            $riwayat = ambilData('parkir', [
                'ID_kendaraan' => $idKendaraan
            ]);

            if (!empty($riwayat)) {

                throw new Exception(
                    'Kendaraan tidak dapat dihapus karena memiliki riwayat parkir.'
                );

            }

            $bulk->delete(

                [
                    'ID_kendaraan' => $idKendaraan
                ],

                [
                    'limit' => 1
                ]

            );

            $pesan = 'Kendaraan berhasil dihapus.';

        } else {

            throw new Exception(
                'Aksi tidak dikenali.'
            );

        }

        $manager->executeBulkWrite(
            $database . '.kendaraan',
            $bulk
        );

        $_SESSION['flash_kendaraan'] = $pesan;

        header('Location: kendaraan.php');
        exit;

    } catch (MongoDB\Driver\Exception\Exception $ex) {

        error_log($ex->getMessage());

        $error = 'Operasi database gagal.';

    } catch (Exception $ex) {

        $error = $ex->getMessage();

    }

}

/* MODE EDIT */

$edit = null;

if (!empty($_GET['edit'])) {

    $hasil = ambilData('kendaraan', [
        'ID_kendaraan' => $_GET['edit']
    ]);

    $edit = $hasil[0] ?? null;

}

/* DATA PELANGGAN */

$daftarPelanggan = ambilData(

    'pelanggan',

    [],

    [
        'sort' => ['_id' => 1]
    ]

);

$mapPelanggan = [];

foreach ($daftarPelanggan as $p) {

    $mapPelanggan[$p->ID_pelanggan] =
        $p->Nama_pelanggan;

}

/* DATA KENDARAAN */

$daftarKendaraan = ambilData(

    'kendaraan',

    [],

    [
        'sort' => ['_id' => 1]
    ]

);

$totalKendaraan = count($daftarKendaraan);

/* RIWAYAT PARKIR */

$riwayatKendaraan = [];

foreach (ambilData('parkir') as $p) {

    $riwayatKendaraan[$p->ID_kendaraan] = true;

}

$jenisAwal = $edit->Jenis_kendaraan ?? 'Motor';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Data Kendaraan — SiParkir</title>

    <link rel="stylesheet"
          href="assets/css/operasional.css">

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">

</head>

<body>

<div class="app-layout">

    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="workspace">

        <!-- HEADER -->

        <header class="topbar">

            <div>

                <h1>Data Kendaraan</h1>

                <p>
                    <?= date('d/m/Y') ?> •
                    Kelola data kendaraan dan tarif per menit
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

            <div class="master-grid">

                <!-- FORM KENDARAAN -->

                <section class="panel master-form">

                    <div class="panel-header">

                        <h2>

                            <?= $edit
                                ? 'Edit Kendaraan'
                                : 'Tambah Kendaraan' ?>

                        </h2>

                        <span class="mode-badge">

                            <?= $edit
                                ? 'Mode Edit'
                                : 'Mode Tambah' ?>

                        </span>

                    </div>

                    <?php if ($sukses): ?>

                        <div class="alert-success">

                            <span class="material-symbols-outlined">
                                check_circle
                            </span>

                            <?= e($sukses) ?>

                        </div>

                    <?php endif; ?>

                    <?php if ($error): ?>

                        <div class="alert-error">

                            <?= e($error) ?>

                        </div>

                    <?php endif; ?>

                    <form method="POST">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($_SESSION['csrf_token']) ?>">

                        <input type="hidden"
                               name="aksi"
                               value="<?= $edit ? 'edit' : 'tambah' ?>">

                        <input type="hidden"
                               name="id_kendaraan"
                               value="<?= e($edit->ID_kendaraan ?? '') ?>">

                        <!-- ID KENDARAAN -->

                        <div class="field-group">

                            <label>ID Kendaraan</label>

                            <input type="text"
                                   value="<?= e($edit->ID_kendaraan ?? 'Otomatis saat disimpan') ?>"
                                   readonly>

                        </div>

                        <!-- NOMOR PLAT -->

                        <div class="field-group">

                            <label for="no_plat">
                                Nomor Plat
                            </label>

                            <input type="text"
                                   id="no_plat"
                                   name="no_plat"
                                   placeholder="AE 1234 AB"
                                   value="<?= e($edit->No_plat ?? '') ?>"
                                   style="text-transform: uppercase"
                                   required>

                        </div>

                        <!-- JENIS KENDARAAN -->

                        <div class="field-group">

                            <label for="jenis">
                                Jenis Kendaraan
                            </label>

                            <select id="jenis"
                                    name="jenis"
                                    onchange="updateTarif()"
                                    required>

                                <?php foreach ($tarif as $j => $harga): ?>

                                    <option
                                        value="<?= e($j) ?>"
                                        <?= $jenisAwal === $j ? 'selected' : '' ?>>

                                        <?= e($j) ?>

                                        (Rp <?= number_format($harga, 0, ',', '.') ?>/menit)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- MERK KENDARAAN -->

                        <div class="field-group">

                            <label for="merk">
                                Merk Kendaraan
                            </label>

                            <input type="text"
                                   id="merk"
                                   name="merk"
                                   placeholder="Contoh: Honda Vario"
                                   value="<?= e($edit->Merk_kendaraan ?? '') ?>"
                                   required>

                        </div>

                        <!-- PEMILIK -->

                        <div class="field-group">

                            <label for="id_pelanggan">
                                ID Pelanggan (Wajib)
                            </label>

                            <select id="id_pelanggan"
                                    name="id_pelanggan"
                                    required>

                                <option value="">
                                    Pilih pelanggan
                                </option>

                                <?php foreach ($daftarPelanggan as $p): ?>

                                    <option
                                        value="<?= e($p->ID_pelanggan) ?>"
                                        <?= ($edit->ID_pelanggan ?? '') === $p->ID_pelanggan ? 'selected' : '' ?>>

                                        <?= e($p->ID_pelanggan) ?>

                                        —

                                        <?= e($p->Nama_pelanggan) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <p class="field-hint">

                                Pelanggan belum terdaftar?

                                <a href="pelanggan.php"
                                   class="next-link">

                                    Tambah pelanggan

                                </a>

                            </p>

                        </div>

                        <!-- TARIF OTOMATIS -->

                        <div class="tarif-preview">

                            <label>Tarif Otomatis</label>

                            <strong id="tarifOtomatis">

                                Rp <?= number_format(
                                    $tarif[$jenisAwal] ?? 0,
                                    0, ',', '.'
                                ) ?>

                            </strong>

                            <small>/ menit</small>

                        </div>

                        <div class="form-actions">

                            <a href="kendaraan.php"
                               class="button button-outline">

                                Batal

                            </a>

                            <button type="submit"
                                    class="button button-primary">

                                <?= $edit
                                    ? 'Simpan Perubahan'
                                    : 'Simpan Kendaraan' ?>

                            </button>

                        </div>

                    </form>

                </section>

                <!-- DAFTAR KENDARAAN -->

                <section class="panel master-table">

                    <div class="table-header">

                        <div>

                            <h2>Daftar Kendaraan</h2>

                            <p>
                                Kendaraan yang memiliki riwayat
                                parkir tidak dapat dihapus.
                            </p>

                        </div>

                        <div class="search-box">

                            <span class="material-symbols-outlined">
                                search
                            </span>

                            <input type="search"
                                   id="cariKendaraan"
                                   placeholder="Cari kendaraan..."
                                   oninput="filterKendaraan()">

                        </div>

                    </div>

                    <div class="table-scroll">

                        <table>

                            <thead>

                                <tr>

                                    <th>ID Kendaraan</th>
                                    <th>No. Plat</th>
                                    <th>Jenis</th>
                                    <th>Merk</th>
                                    <th>Pelanggan</th>
                                    <th>Aksi</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($daftarKendaraan as $k): ?>

                                    <?php

                                    $jenis = $k->Jenis_kendaraan;

                                    $namaPemilik = $mapPelanggan[
                                        $k->ID_pelanggan
                                    ] ?? '-';

                                    $punyaRiwayat = isset(
                                        $riwayatKendaraan[
                                            $k->ID_kendaraan
                                        ]
                                    );

                                    ?>

                                    <tr class="kendaraan-row">

                                        <td class="ticket-id">

                                            <?= e($k->ID_kendaraan) ?>

                                        </td>

                                        <td class="plat-number">

                                            <?= e($k->No_plat) ?>

                                        </td>

                                        <td>

                                            <span class="jenis-badge jenis-<?= e(strtolower($jenis)) ?>">

                                                <span class="material-symbols-outlined">

                                                    <?= e($ikonJenis[$jenis] ?? 'directions_car') ?>

                                                </span>

                                                <?= e($jenis) ?>

                                            </span>

                                        </td>

                                        <td>

                                            <?= e($k->Merk_kendaraan) ?>

                                        </td>

                                        <td>

                                            <span class="owner-name">

                                                <?= e($namaPemilik) ?>

                                            </span>

                                            <small class="owner-id">

                                                <?= e($k->ID_pelanggan) ?>

                                            </small>

                                        </td>

                                        <td>

                                            <div class="row-actions">

                                                <!-- EDIT -->

                                                <a href="?edit=<?= urlencode($k->ID_kendaraan) ?>"
                                                   class="icon-button icon-edit"
                                                   title="Edit kendaraan"
                                                   aria-label="Edit kendaraan">

                                                    <span class="material-symbols-outlined">
                                                        edit
                                                    </span>

                                                </a>

                                                <!-- HAPUS -->

                                                <?php if ($punyaRiwayat): ?>

                                                    <button type="button"
                                                            class="icon-button icon-disabled"
                                                            title="Kendaraan memiliki riwayat parkir"
                                                            aria-label="Kendaraan tidak dapat dihapus"
                                                            disabled>

                                                        <span class="material-symbols-outlined">
                                                            lock
                                                        </span>

                                                    </button>

                                                <?php else: ?>

                                                    <form method="POST"
                                                          onsubmit="return confirm('Yakin ingin menghapus kendaraan ini?')">

                                                        <input type="hidden"
                                                               name="csrf_token"
                                                               value="<?= e($_SESSION['csrf_token']) ?>">

                                                        <input type="hidden"
                                                               name="aksi"
                                                               value="hapus">

                                                        <input type="hidden"
                                                               name="id_kendaraan"
                                                               value="<?= e($k->ID_kendaraan) ?>">

                                                        <button type="submit"
                                                                class="icon-button icon-delete"
                                                                title="Hapus kendaraan"
                                                                aria-label="Hapus kendaraan">

                                                            <span class="material-symbols-outlined">
                                                                delete
                                                            </span>

                                                        </button>

                                                    </form>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                                <tr id="emptyKendaraan"
                                    <?= $totalKendaraan > 0 ? 'hidden' : '' ?>>

                                    <td colspan="6"
                                        class="empty-state">

                                        <span class="material-symbols-outlined">
                                            directions_car
                                        </span>

                                        Kendaraan tidak ditemukan.

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <div class="table-footer">

                        <span id="jumlahKendaraan">

                            <?= $totalKendaraan ?>
                            kendaraan terdaftar

                        </span>

                        <a href="kendaraan_masuk.php"
                           class="next-link">

                            Catat Kendaraan Masuk →

                        </a>

                    </div>

                </section>

            </div>

        </main>

    </div>

</div>

<script>

/* TARIF OTOMATIS */

const tarif = <?= json_encode($tarif) ?>;

function updateTarif() {

    const jenis = document
        .getElementById('jenis')
        .value;

    const harga = tarif[jenis] || 0;

    document
        .getElementById('tarifOtomatis')
        .textContent =
            'Rp ' + harga.toLocaleString('id-ID');

}

/* PENCARIAN KENDARAAN */

function filterKendaraan() {

    const keyword = document
        .getElementById('cariKendaraan')
        .value.toLowerCase();

    let jumlah = 0;

    document
        .querySelectorAll('.kendaraan-row')
        .forEach(row => {

            const cocok = row.textContent
                .toLowerCase()
                .includes(keyword);

            row.hidden = !cocok;

            if (cocok) jumlah++;

        });

    document
        .getElementById('emptyKendaraan')
        .hidden = jumlah !== 0;

    document
        .getElementById('jumlahKendaraan')
        .textContent =
            jumlah + ' kendaraan ditampilkan';

}

updateTarif();

</script>

</body>

</html>
