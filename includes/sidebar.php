
<?php

$halamanAktif = basename($_SERVER['PHP_SELF']);

$namaSidebar = $_SESSION['Nama_petugas'] ?? 'Petugas';

$inisialSidebar = strtoupper(substr($namaSidebar, 0, 2));

$shiftSidebar = '-';

$querySidebar = new MongoDB\Driver\Query([
    'ID_petugas' => $_SESSION['ID_petugas']
]);

$petugasSidebar = $manager->executeQuery(
    $database . '.petugas',
    $querySidebar
)->toArray();

$shiftSidebar = $petugasSidebar[0]->shift ?? '-';

$menuSidebar = [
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

?>

<aside class="sidebar">

    <div class="sidebar-top">

        <div class="brand">

            <div class="brand-icon">
                <span class="material-symbols-outlined">
                    local_parking
                </span>
            </div>

            <div>
                <strong>SiParkir</strong>
                <small>UNIDA Gontor • Pos Utama</small>
            </div>

        </div>

        <nav>

            <?php foreach ($menuSidebar as $judul => $items): ?>

                <div class="nav-group">

                    <div class="nav-label">
                        <?= htmlspecialchars($judul) ?>
                    </div>

                    <?php foreach ($items as $item): ?>

                        <a href="<?= htmlspecialchars($item[0]) ?>"
                           class="nav-link <?= $halamanAktif === $item[0] ? 'active' : '' ?>">

                            <span class="material-symbols-outlined">
                                <?= htmlspecialchars($item[1]) ?>
                            </span>

                            <?= htmlspecialchars($item[2]) ?>

                        </a>

                    <?php endforeach; ?>

                </div>

            <?php endforeach; ?>

        </nav>

    </div>

    <div class="profile">

        <div class="avatar">
            <?= htmlspecialchars($inisialSidebar) ?>
        </div>

        <div class="profile-info">

            <strong>
                <?= htmlspecialchars($namaSidebar) ?>
            </strong>

            <small>
                Petugas • Shift <?= htmlspecialchars($shiftSidebar) ?>
            </small>

        </div>

        <form action="logout.php" method="POST">

            <?php if (!empty($_SESSION['csrf_token'])): ?>

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <?php endif; ?>

            <button class="logout-button"
                    type="submit"
                    title="Logout"
                    aria-label="Logout">

                <span class="material-symbols-outlined">
                    power_settings_new
                </span>

            </button>

        </form>

    </div>

</aside>
