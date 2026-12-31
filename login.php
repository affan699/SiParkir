
<?php

session_start();

require_once __DIR__ . '/config/database.php';

$error = "";

if (isset($_SESSION['ID_petugas'])) {
    header("Location: dashboard.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $query = new MongoDB\Driver\Query(
        ['Username' => $username],
        ['limit' => 1]
    );

    $data = $manager->executeQuery(
        "$database.petugas",
        $query
    )->toArray();

    $petugas = $data[0] ?? null;

    if ($petugas && password_verify(
        $password,
        (string) $petugas->Password
    )) {

        session_regenerate_id(true);

        $_SESSION['ID_petugas'] = $petugas->ID_petugas;
        $_SESSION['Nama_petugas'] = $petugas->Nama_petugas;
        $_SESSION['Username'] = $petugas->Username;
        $_SESSION['shift'] = $petugas->shift;

        header("Location: dashboard.php");
        exit;

    } else {
        $error = "Username atau password salah!";
    }
}

?>


<!DOCTYPE html>
<html lang="id">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Login Petugas — SiParkir</title>

    <link rel="stylesheet"
        href="assets/css/login.css">

    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">

</head>

<body>

    <main class="login-wrapper">

        <div class="brand">

            <div class="brand-icon">

                <span class="material-symbols-outlined">
                    local_parking
                </span>

            </div>

            <h1>Sistem Parkir Otomatis</h1>

            <p>
                SiParkir UNIDA Gontor • Portal Petugas
            </p>

        </div>

        <section class="login-card">

            <div class="login-header">

                <div>

                    <h2>Login Petugas</h2>

                    <p>
                        Masukkan username dan password
                        akun pos parkir.
                    </p>

                </div>

                <span class="badge-pos">
                    Pos Utama
                </span>

            </div>

            <?php if (!empty($error)): ?>

                <div class="alert-error" role="alert">

                    <?= htmlspecialchars($error) ?>

                </div>

            <?php endif; ?>

            <form method="POST">

                <?php if (!empty($_SESSION['csrf_token'])): ?>

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <?php endif; ?>

                <div class="form-group">

                    <label for="username">
                        Username
                    </label>

                    <div class="input-wrapper">

                        <span class="material-symbols-outlined">
                            person
                        </span>

                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Masukkan username"
                            autocomplete="username"
                            required>

                    </div>

                </div>

                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <div class="input-wrapper">

                        <span class="material-symbols-outlined">
                            lock
                        </span>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            required>

                        <button
                            type="button"
                            class="toggle-password"
                            aria-label="Tampilkan password"
                            onclick="togglePassword()">

                            <span
                                id="eye-icon"
                                class="material-symbols-outlined">

                                visibility

                            </span>

                        </button>

                    </div>

                </div>

                <button type="submit" class="btn-login">

                    <span class="material-symbols-outlined">
                        login
                    </span>

                    Masuk ke Sistem Parkir

                </button>

            </form>

            <div class="login-footer">

                SiParkir • UNIDA Gontor

            </div>

        </section>

        <div class="tarif-footer">

            Tarif Berlaku<br>

            Motor Rp100/menit • Mobil Rp200/menit
            • Truk Rp300/menit

        </div>

    </main>

    <script>

        function togglePassword() {

            const password =
                document.getElementById("password");

            const eye =
                document.getElementById("eye-icon");

            const show = password.type === "password";

            password.type = show ? "text" : "password";

            eye.textContent = show
                ? "visibility_off"
                : "visibility";

            eye.parentElement.setAttribute(
                "aria-label",
                show
                    ? "Sembunyikan password"
                    : "Tampilkan password"
            );

        }

    </script>

</body>
</html>

