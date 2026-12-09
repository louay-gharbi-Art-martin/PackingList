<?php
// src/Views/auth/login.php : écran de connexion (page autonome, layout auth_layout.php).
$baseUrl = $baseUrl ?? BASE_URL;
if (session_status() === PHP_SESSION_NONE) { session_start(); }

$messages = [];
foreach ([FLASH_ERROR => 'error', FLASH_WARNING => 'warning', FLASH_INFO => 'info', FLASH_SUCCESS => 'success'] as $key => $type) {
    if (isset($_SESSION[$key])) {
        $messages[] = ['type' => $type, 'text' => $_SESSION[$key]];
        unset($_SESSION[$key]);
    }
}
if (!empty($error)) $messages[] = ['type' => 'error', 'text' => $error];

$sites = ['BK1 Armature', 'BK2 Moulage', 'BK3 Confection', 'BK4 Ornement', 'AMF Réception'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(\App\Lib\Csrf::token(), ENT_QUOTES) ?>">
    <title>Connexion — PackingList by Art Martin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=Poppins:wght@500;600;700&amp;display=swap" rel="stylesheet">
    <style>
        :root { --accent: #D42A1E; --ink: #1F2A44; --muted: #5B6673; --line: #E3E6EA; --bg: #F4F5F7; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); font-family: Inter, system-ui, -apple-system, "Segoe UI", Arial, sans-serif; color: var(--ink); }
        .login-page { min-height: 100vh; display: flex; flex-wrap: wrap; }
        .poppins { font-family: Poppins, Inter, system-ui, "Segoe UI", Arial, sans-serif; }

        /* Identité animée */
        .brand { flex: 1 1 460px; min-height: 420px; padding: 48px 32px; background: #FFFFFF; border-right: 1px solid var(--line);
                 display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 28px; }
        .stage { position: relative; width: 260px; height: 270px; }
        .stage > div, .am-box > div { position: absolute; }
        .am-shadow { left: 40px; top: 252px; width: 180px; height: 14px; border-radius: 50%; background: var(--ink); opacity: .22; }
        .am-box { inset: 0; }
        .box-inside { inset: 0; background: #262626; clip-path: polygon(30px 140px, 230px 140px, 214px 126px, 46px 126px); }
        .card-slot { left: 82px; top: 150px; width: 96px; height: 82px; }
        .am-card { width: 96px; height: 82px; border-radius: 6px; background: var(--accent); color: #FFFFFF; display: flex; align-items: center; justify-content: center;
                   font-weight: 600; font-size: 46px; letter-spacing: -2px; line-height: 1; box-shadow: 0 6px 14px rgba(0,0,0,.18); }
        .box-front { left: 30px; top: 140px; width: 200px; height: 112px; background: #3A3A3A; border-radius: 0 0 4px 4px; }
        .box-rim { left: 30px; top: 140px; width: 200px; height: 10px; background: #2E2E2E; }
        .am-flap-l, .am-flap-r { inset: 0; background: #4A4A4A; }
        .am-flap-l { clip-path: polygon(30px 140px, 130px 140px, 108px 110px, 2px 118px); }
        .am-flap-r { clip-path: polygon(130px 140px, 230px 140px, 258px 118px, 152px 110px); }
        .brand-text { display: flex; flex-direction: column; align-items: center; gap: 6px; text-align: center; }
        .brand-text h1 { margin: 0; font-size: 46px; line-height: 1.1; font-weight: 700; color: #333333; }
        .brand-text h1 span { color: var(--accent); }
        .brand-text p { margin: 0; font-size: 15px; font-weight: 500; color: #4D5560; }

        /* Formulaire */
        .form-side { flex: 1 1 420px; padding: 56px 32px; display: flex; align-items: center; justify-content: center; }
        .login-form { width: 100%; max-width: 380px; display: flex; flex-direction: column; gap: 18px; }
        .login-form h2 { margin: 0; font-size: 28px; font-weight: 600; }
        .login-form .intro { display: flex; flex-direction: column; gap: 6px; }
        .login-form .intro p, .login-form .help { margin: 0; font-size: 14px; color: var(--muted); }
        .login-form .help { font-size: 13px; }
        .login-form label { display: flex; flex-direction: column; gap: 6px; font-size: 13px; font-weight: 600; color: #2B3540; }
        .login-form input { height: 48px; padding: 0 14px; border: 1px solid #D5DAE0; border-radius: 10px; background: #FFFFFF; font: inherit; font-size: 15px; font-weight: 400; color: var(--ink); }
        .login-form input:focus { outline: none; border-color: var(--ink); box-shadow: 0 0 0 3px rgba(31,42,68,.15); }
        .pwd-wrap { position: relative; display: flex; }
        .pwd-wrap input { flex: 1; min-width: 0; padding-right: 48px; }
        .pwd-toggle { position: absolute; top: 0; right: 0; width: 48px; height: 48px; border: 0; background: transparent; color: var(--muted);
                      display: flex; align-items: center; justify-content: center; cursor: pointer; border-radius: 0 10px 10px 0; }
        .pwd-toggle:hover { color: var(--ink); }
        .pwd-toggle:focus-visible { outline: 3px solid rgba(31,42,68,.25); outline-offset: -3px; }
        .pwd-toggle svg { width: 20px; height: 20px; }
        .pwd-toggle .eye-off { display: none; }
        .pwd-toggle[aria-pressed="true"] .eye { display: none; }
        .pwd-toggle[aria-pressed="true"] .eye-off { display: block; }
        .login-form .btn-submit { height: 50px; border: 0; border-radius: 10px; background: var(--accent); color: #FFFFFF; font: inherit; font-size: 15px; font-weight: 600; cursor: pointer; }
        .login-form .btn-submit:hover { background: #B3221A; }
        .login-form .btn-submit:focus-visible { outline: 3px solid rgba(212,42,30,.35); outline-offset: 2px; }
        .msg { padding: 10px 14px; border-radius: 10px; font-size: 14px; border: 1px solid; }
        .msg-error   { background: #FDECEA; color: #8A1C14; border-color: #F5C2BD; }
        .msg-warning { background: #FFF6E0; color: #7A5400; border-color: #F3DDA4; }
        .msg-info    { background: #E8F1FA; color: #0C4A6E; border-color: #BFD8EE; }
        .msg-success { background: #E7F5EC; color: #155724; border-color: #BFE3CB; }
        .sites { display: flex; flex-wrap: wrap; gap: 6px; padding-top: 8px; border-top: 1px solid var(--line); }
        .sites span { font-size: 12px; padding: 3px 9px; border-radius: 999px; background: #E9ECF3; color: var(--ink); }

        /* Animations : le carré « am » sort du carton, oscille puis replonge (boucle 4,5 s) */
        @keyframes am-pop {
            0%, 8%    { transform: translateY(0) rotate(0deg); }
            24%       { transform: translateY(-122px) rotate(-14deg); }
            32%       { transform: translateY(-104px) rotate(-7deg); }
            44%       { transform: translateY(-112px) rotate(-10deg); }
            56%       { transform: translateY(-106px) rotate(-6deg); }
            68%       { transform: translateY(-110px) rotate(-9deg); }
            86%, 100% { transform: translateY(0) rotate(0deg); }
        }
        @keyframes box-bump {
            0%, 14%, 30%, 82%, 100% { transform: scale(1, 1); }
            20% { transform: scale(1.04, .94); }
            90% { transform: scale(1.03, .96); }
        }
        @keyframes flap-left  { 0%, 14%, 34%, 100% { transform: rotate(0deg); } 22% { transform: rotate(-6deg); } }
        @keyframes flap-right { 0%, 14%, 34%, 100% { transform: rotate(0deg); } 22% { transform: rotate(6deg); } }
        @keyframes shadow-pulse { 0%, 14%, 30%, 100% { transform: scaleX(1); opacity: .22; } 20% { transform: scaleX(1.08); opacity: .3; } }
        @keyframes rise-in { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
        .am-card   { animation: am-pop 4.5s cubic-bezier(.34,1.3,.5,1) infinite; transform-origin: 50% 100%; }
        .am-box    { animation: box-bump 4.5s ease-in-out infinite; transform-origin: 50% 100%; }
        .am-flap-l { animation: flap-left 4.5s ease-in-out infinite; transform-origin: 30px 140px; }
        .am-flap-r { animation: flap-right 4.5s ease-in-out infinite; transform-origin: 230px 140px; }
        .am-shadow { animation: shadow-pulse 4.5s ease-in-out infinite; }
        .am-title  { animation: rise-in .7s ease-out .2s both; }
        .am-sub    { animation: rise-in .7s ease-out .45s both; }
        @media (prefers-reduced-motion: reduce) {
            .am-card, .am-box, .am-flap-l, .am-flap-r, .am-shadow, .am-title, .am-sub { animation: none; }
            .am-card { transform: translateY(-108px) rotate(-8deg); }
        }
        @media (max-width: 520px) {
            .brand, .form-side { flex-basis: 100%; min-width: 0; }
            .brand { min-height: 0; padding: 32px 16px; border-right: 0; border-bottom: 1px solid var(--line); }
            .form-side { padding: 32px 16px; }
        }
    </style>
</head>
<body>
<div class="login-page">

    <!-- Identité animée -->
    <section class="brand">
        <div class="stage" role="img" aria-label="Logo Art Martin sortant d'un carton">
            <div class="am-shadow"></div>
            <div class="am-box">
                <div class="box-inside"></div>
                <div class="card-slot"><div class="am-card poppins">am</div></div>
                <div class="box-front"></div>
                <div class="box-rim"></div>
                <div class="am-flap-l"></div>
                <div class="am-flap-r"></div>
            </div>
        </div>
        <div class="brand-text poppins">
            <h1 class="am-title">Packing<span>List</span></h1>
            <p class="am-sub">by Art Martin</p>
        </div>
    </section>

    <!-- Formulaire -->
    <section class="form-side">
        <form class="login-form" action="<?= htmlspecialchars($baseUrl) ?>/login" method="post">
            <?= \App\Lib\Csrf::field() ?>
            <div class="intro">
                <h2 class="poppins">Connexion</h2>
                <p>Identifiez-vous avec votre compte atelier.</p>
            </div>

            <?php foreach ($messages as $m): ?>
                <div class="msg msg-<?= $m['type'] ?>" role="<?= $m['type'] === 'error' ? 'alert' : 'status' ?>"><?= htmlspecialchars($m['text']) ?></div>
            <?php endforeach; ?>

            <label for="username">Identifiant
                <input type="text" id="username" name="username" autocomplete="username" required autofocus
                       value="<?= htmlspecialchars(isset($request) ? (string)$request->post('username', '') : '') ?>">
            </label>
            <label for="password">Mot de passe
                <span class="pwd-wrap">
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                    <button type="button" class="pwd-toggle" id="pwdToggle" aria-pressed="false" aria-controls="password"
                            aria-label="Afficher le mot de passe" title="Afficher le mot de passe">
                        <svg class="eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                        <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                            <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                            <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>
                        </svg>
                    </button>
                </span>
            </label>
            <button type="submit" class="btn-submit">Se connecter</button>
            <p class="help">Mot de passe oublié ? Contactez un administrateur.</p>
            <div class="sites">
                <?php foreach ($sites as $s): ?><span><?= htmlspecialchars($s) ?></span><?php endforeach; ?>
            </div>
        </form>
    </section>
</div>
<script>
// Œil : affiche / masque le mot de passe ; on le remasque à l'envoi du formulaire.
(function () {
    var btn = document.getElementById('pwdToggle'), input = document.getElementById('password');
    btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        var label = show ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
        btn.setAttribute('aria-label', label);
        btn.title = label;
        input.focus();
    });
    input.form.addEventListener('submit', function () { input.type = 'password'; });
})();
</script>
</body>
</html>
