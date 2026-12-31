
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

$error = '';

$sukses = $_SESSION['flash_pelanggan'] ?? '';

unset($_SESSION['flash_pelanggan']);

/* PROSES CRUD */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception('Permintaan tidak valid.');
        }

        $aksi = $_POST['aksi'] ?? '';

        $bulk = new MongoDB\Driver\BulkWrite();

        if ($aksi === 'tambah' || $aksi === 'edit') {

            $nama = trim($_POST['nama'] ?? '');
            $no_hp = trim($_POST['no_hp'] ?? '');
            $alamat = trim($_POST['alamat'] ?? '');

            if ($nama === '' || $no_hp === '' || $alamat === '') {

                throw new Exception(
                    'Semua data wajib diisi.'
                );

            }

            if ($aksi === 'tambah') {

                $id = getNextId('pelanggan');

                $bulk->insert([
                    '_id' => $id,
                    'ID_pelanggan' => sprintf('PL%03d', $id),
                    'Nama_pelanggan' => $nama,
                    'No_hp' => $no_hp,
                    'Alamat' => $alamat
                ]);

                $pesan = 'Data pelanggan berhasil ditambahkan.';

            } else {

                $idPelanggan = $_POST['id_pelanggan'] ?? '';

                $bulk->update(
                    ['ID_pelanggan' => $idPelanggan],
                    [
                        '$set' => [
                            'Nama_pelanggan' => $nama,
                            'No_hp' => $no_hp,
                            'Alamat' => $alamat
                        ]
                    ],
                    ['multi' => false, 'upsert' => false]
                );

                $pesan = 'Data pelanggan berhasil diperbarui.';

            }

        } elseif ($aksi === 'hapus') {

            $idPelanggan = $_POST['id_pelanggan'] ?? '';

            $kendaraan = ambilData('kendaraan', [
                'ID_pelanggan' => $idPelanggan
            ]);

            if (count($kendaraan) > 0) {

                throw new Exception(
                    'Pelanggan tidak dapat dihapus karena masih memiliki kendaraan terdaftar.'
                );

            }

            $bulk->delete(
                ['ID_pelanggan' => $idPelanggan],
                ['limit' => 1]
            );

            $pesan = 'Data pelanggan berhasil dihapus.';

        } else {

            throw new Exception('Aksi tidak dikenali.');

        }

        $manager->executeBulkWrite(
            $database . '.pelanggan',
            $bulk
        );

        $_SESSION['flash_pelanggan'] = $pesan;

        header('Location: pelanggan.php');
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

    $hasil = ambilData('pelanggan', [
        'ID_pelanggan' => $_GET['edit']
    ]);

    $edit = $hasil[0] ?? null;

}

/* DAFTAR PELANGGAN */

$daftarPelanggan = ambilData(
    'pelanggan',
    [],
    ['sort' => ['_id' => 1]]
);

$totalPelanggan = count($daftarPelanggan);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Data Pelanggan — SiParkir</title>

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

                <h1>Data Pelanggan</h1>

                <p>
                    <?= date('d/m/Y') ?> •
                    Kelola data pelanggan parkir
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

                <!-- FORM PELANGGAN -->

                <section class="panel master-form">

                    <div class="panel-header">

                        <h2>
                            <?= $edit ? 'Edit Pelanggan' : 'Tambah Pelanggan' ?>
                        </h2>

                        <span class="mode-badge">
                            <?= $edit ? 'Mode Edit' : 'Mode Tambah' ?>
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
                               name="id_pelanggan"
                               value="<?= e($edit->ID_pelanggan ?? '') ?>">

                        <div class="field-group">

                            <label>ID Pelanggan</label>

                            <input type="text"
                                   value="<?= e($edit->ID_pelanggan ?? 'Otomatis saat disimpan') ?>"
                                   readonly>

                        </div>

                        <div class="field-group">

                            <label for="nama">
                                Nama Lengkap
                            </label>

                            <input type="text"
                                   id="nama"
                                   name="nama"
                                   placeholder="Masukkan nama pelanggan"
                                   value="<?= e($edit->Nama_pelanggan ?? '') ?>"
                                   required>

                        </div>

                        <div class="field-group">

                            <label for="no_hp">
                                Nomor HP
                            </label>

                            <input type="tel"
                                   id="no_hp"
                                   name="no_hp"
                                   placeholder="08xxxxxxxxxx"
                                   value="<?= e($edit->No_hp ?? '') ?>"
                                   required>

                        </div>

                        <div class="field-group">

                            <label for="alamat">
                                Alamat
                            </label>

                            <textarea id="alamat"
                                      name="alamat"
                                      placeholder="Masukkan alamat pelanggan"
                                      required><?= e($edit->Alamat ?? '') ?></textarea>

                        </div>

                        <div class="form-actions">

                            <a href="pelanggan.php"
                               class="button button-outline">

                                Batal

                            </a>

                            <button type="submit"
                                    class="button button-primary">

                                <?= $edit ? 'Simpan Perubahan' : 'Simpan Pelanggan' ?>

                            </button>

                        </div>

                    </form>

                </section>

                <!-- DAFTAR PELANGGAN -->

                <section class="panel master-table">

                    <div class="table-header">

                        <div>

                            <h2>Daftar Pelanggan</h2>

                            <p>
                                Urutan berdasarkan ID Pelanggan.
                            </p>

                        </div>

                        <div class="search-box">

                            <span class="material-symbols-outlined">
                                search
                            </span>

                            <input type="search"
                                   id="cariPelanggan"
                                   placeholder="Cari pelanggan..."
                                   oninput="filterPelanggan()">

                        </div>

                    </div>

                    <div class="table-scroll">

                        <table>

                            <thead>

                                <tr>
                                    <th>ID Pelanggan</th>
                                    <th>Nama</th>
                                    <th>No. HP</th>
                                    <th>Alamat</th>
                                    <th>Aksi</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($daftarPelanggan as $p): ?>

                                    <tr class="pelanggan-row">

                                        <td class="ticket-id">
                                            <?= e($p->ID_pelanggan) ?>
                                        </td>

                                        <td>
                                            <?= e($p->Nama_pelanggan) ?>
                                        </td>

                                        <td>
                                            <?= e($p->No_hp) ?>
                                        </td>

                                        <td>
                                            <?= e($p->Alamat) ?>
                                        </td>

                                        <td>

                                            <div class="row-actions">

                                                <a href="?edit=<?= urlencode($p->ID_pelanggan) ?>"
                                                   class="icon-button icon-edit"
                                                   title="Edit pelanggan"
                                                   aria-label="Edit pelanggan">

                                                    <span class="material-symbols-outlined">
                                                        edit
                                                    </span>

                                                </a>

                                                <form method="POST"
                                                      onsubmit="return confirm('Yakin ingin menghapus pelanggan ini?')">

                                                    <input type="hidden"
                                                           name="csrf_token"
                                                           value="<?= e($_SESSION['csrf_token']) ?>">

                                                    <input type="hidden"
                                                           name="aksi"
                                                           value="hapus">

                                                    <input type="hidden"
                                                           name="id_pelanggan"
                                                           value="<?= e($p->ID_pelanggan) ?>">

                                                    <button type="submit"
                                                            class="icon-button icon-delete"
                                                            title="Hapus pelanggan"
                                                            aria-label="Hapus pelanggan">

                                                        <span class="material-symbols-outlined">
                                                            delete
                                                        </span>

                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                                <tr id="emptyPelanggan"
                                    <?= $totalPelanggan > 0 ? 'hidden' : '' ?>>

                                    <td colspan="5"
                                        class="empty-state">

                                        <span class="material-symbols-outlined">
                                            group
                                        </span>

                                        Pelanggan tidak ditemukan.

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                    <div class="table-footer">

                        <span id="jumlahPelanggan">

                            <?= $totalPelanggan ?> pelanggan terdaftar

                        </span>

                        <a href="kendaraan.php"
                           class="next-link">

                            Lanjut ke Data Kendaraan →

                        </a>

                    </div>

                </section>

            </div>

        </main>

    </div>

</div>

<script>

function filterPelanggan() {

    const keyword = document
        .getElementById('cariPelanggan')
        .value.toLowerCase();

    let jumlah = 0;

    document.querySelectorAll('.pelanggan-row').forEach(row => {

        const cocok = row.textContent
            .toLowerCase()
            .includes(keyword);

        row.hidden = !cocok;

        if (cocok) jumlah++;

    });

    document.getElementById('emptyPelanggan').hidden =
        jumlah !== 0;

    document.getElementById('jumlahPelanggan').textContent =
        jumlah + ' pelanggan ditampilkan';

}

</script>

</body>

</html>
