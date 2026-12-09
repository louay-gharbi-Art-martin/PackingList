<?php
// src/Views/profile/index.php
// Variables attendues: $user (App\Models\User, rôles et site chargés), $errors, $request, $baseUrl
// Mise en page « Mon profil » (palette Art Martin) : carte d'identité à gauche, informations et mot de passe à droite.
$errors = $errors ?? [];
$isInfoPost = $request->getMethod() === 'POST' && $request->hasPost('email');
$val = fn(string $field, ?string $current) => htmlspecialchars($isInfoPost ? (string)$request->post($field, '') : (string)($current ?? ''));
$initials = mb_strtoupper(mb_substr($user->first_name ?: $user->username, 0, 1) . mb_substr($user->last_name ?? '', 0, 1));
// Nom affiché : « L. Gharbi » (initiale du prénom + nom), sinon le nom d'utilisateur
$displayName = ($user->last_name ?? '') !== ''
    ? (($user->first_name ?? '') !== '' ? mb_strtoupper(mb_substr($user->first_name, 0, 1)) . '. ' : '') . $user->last_name
    : $user->username;
$avatarUrl = \App\Models\User::avatarUrl($user->id);
?>
<style>
    .profile-page { max-width: 1240px; }
    .profile-page .p-card { background: var(--am-surface); border: 1px solid var(--am-border); border-radius: 14px; padding: 26px 26px 24px; }
    .profile-page .p-title { font-family: var(--am-font-title); font-weight: 600; font-size: 1.15rem; color: var(--am-navy); margin: 0 0 14px; }
    .profile-page .form-label { color: var(--am-navy); font-weight: 600; font-size: .9rem; margin-bottom: 6px; }
    .profile-page .form-control { height: 52px; border-radius: 8px; border-color: var(--am-border-btn); font-size: 1rem; padding: 0 14px; }
    .profile-page .form-control:disabled { background: #F1F2F4; color: var(--am-navy); font-family: var(--am-font-mono); }
    .profile-page .form-control::placeholder { color: var(--am-text-2); }
    .profile-page .btn-lg-pill { padding: 12px 22px; border-radius: 8px; font-weight: 600; }

    /* Carte d'identité */
    .profile-id { text-align: center; }
    .profile-avatar { width: 124px; height: 124px; border-radius: 50%; margin: 2px auto 14px; background: var(--am-navy); color: #fff;
                      display: flex; align-items: center; justify-content: center;
                      font-family: var(--am-font-title); font-weight: 600; font-size: 2.6rem; letter-spacing: -.02em; }
    img.profile-avatar { object-fit: cover; background: #fff; border: 1px solid var(--am-border); }
    .profile-id .p-name { font-family: var(--am-font-title); font-weight: 600; font-size: 1.3rem; color: var(--am-navy); margin: 18px 0 8px; }
    .profile-id .p-role { display: inline-block; background: var(--am-groupage-bg); color: var(--am-navy); font-weight: 600; font-size: .85rem;
                          border-radius: 999px; padding: 3px 12px; margin: 0 2px 4px; }
    .profile-id .p-facts { border-top: 1px solid var(--am-border); margin-top: 14px; padding-top: 12px; text-align: left; }
    .profile-id .p-facts div { display: flex; justify-content: space-between; gap: 12px; padding: 3px 0; font-size: .95rem; }
    .profile-id .p-facts span { color: var(--am-text-2); }
    .profile-id .p-facts strong { color: var(--am-navy); font-weight: 700; text-align: right; }
    .profile-id .p-note { color: var(--am-text-2); font-size: .8rem; margin: 12px 0 0; }
    .profile-id .p-photo-del { background: none; border: 0; padding: 0; margin-top: 8px; font-size: .8rem; color: var(--am-text-2); text-decoration: underline; }
    .profile-id .p-photo-del:hover { color: var(--am-danger, #D42A1E); }
</style>

<div class="profile-page">
    <div class="d-flex justify-content-end mb-3">
        <a href="<?= htmlspecialchars($baseUrl) ?>/logout" class="btn btn-outline-danger btn-lg-pill"><i class="fas fa-sign-out-alt me-2"></i>Se déconnecter</a>
    </div>

    <div class="row g-4">
        <!-- Identité -->
        <div class="col-lg-5 col-xl-4">
            <div class="p-card profile-id">
                <?php if ($avatarUrl): ?>
                    <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Photo de profil" class="profile-avatar">
                <?php else: ?>
                    <div class="profile-avatar" aria-hidden="true"><?= htmlspecialchars($initials) ?></div>
                <?php endif; ?>

                <!-- « Changer la photo » ouvre le sélecteur de fichier ; l'envoi part dès qu'une image est choisie -->
                <form action="<?= htmlspecialchars($baseUrl) ?>/profile/photo" method="post" enctype="multipart/form-data" id="photoForm">
                    <?= \App\Lib\Csrf::field() ?>
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="d-none" required
                           onchange="if (this.files.length) this.form.submit();">
                    <label for="photo" class="btn btn-outline-secondary btn-lg-pill mb-0" title="JPG, PNG ou WEBP, 2 Mo max">Changer la photo</label>
                </form>
                <?php if ($avatarUrl): ?>
                    <form action="<?= htmlspecialchars($baseUrl) ?>/profile/photo/delete" method="post" onsubmit="return confirm('Supprimer votre photo de profil ?');">
                        <?= \App\Lib\Csrf::field() ?>
                        <button type="submit" class="p-photo-del">Supprimer la photo</button>
                    </form>
                <?php endif; ?>

                <div class="p-name"><?= htmlspecialchars($displayName) ?></div>
                <div>
                    <?php foreach ($user->roles as $role): ?>
                        <span class="p-role"><?= htmlspecialchars($role->name) ?></span>
                    <?php endforeach; ?>
                    <?php if (!$user->roles): ?><span class="p-role">Aucun rôle</span><?php endif; ?>
                </div>

                <div class="p-facts">
                    <div><span>Site</span><strong><?= $user->site ? htmlspecialchars($user->site->name) . ' (' . htmlspecialchars($user->site->code) . ')' : 'Global (tous)' ?></strong></div>
                    <div><span>Compte créé le</span><strong><?= (new DateTime($user->created_at))->format('d/m/Y') ?></strong></div>
                </div>
                <p class="p-note">Le site et les rôles sont gérés par un administrateur.</p>
            </div>
        </div>

        <div class="col-lg-7 col-xl-8">
            <!-- Informations -->
            <div class="p-card mb-4">
                <h2 class="p-title">Informations</h2>
                <form action="<?= htmlspecialchars($baseUrl) ?>/profile/update" method="post">
                    <?= \App\Lib\Csrf::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="first_name" class="form-label">Prénom</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" maxlength="100" value="<?= $val('first_name', $user->first_name) ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="last_name" class="form-label">Nom</label>
                            <input type="text" class="form-control" id="last_name" name="last_name" maxlength="100" value="<?= $val('last_name', $user->last_name) ?>">
                        </div>
                        <div class="col-md-6">
                            <label for="username_ro" class="form-label">Nom d'utilisateur</label>
                            <input type="text" class="form-control" id="username_ro" value="<?= htmlspecialchars($user->username) ?>" disabled>
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" id="email" name="email" required
                                   placeholder="prenom.nom@exemple.fr" value="<?= $val('email', $user->email) ?>">
                            <?php if (isset($errors['email'])): ?><div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-3">
                        <button type="submit" class="btn btn-primary btn-lg-pill">Enregistrer</button>
                    </div>
                </form>
            </div>

            <!-- Mot de passe -->
            <div class="p-card">
                <h2 class="p-title">Mot de passe</h2>
                <form action="<?= htmlspecialchars($baseUrl) ?>/profile/password" method="post" autocomplete="off">
                    <?= \App\Lib\Csrf::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="current_password" class="form-label">Mot de passe actuel</label>
                            <input type="password" class="form-control <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>" id="current_password" name="current_password" required autocomplete="current-password">
                            <?php if (isset($errors['current_password'])): ?><div class="invalid-feedback"><?= htmlspecialchars($errors['current_password']) ?></div><?php endif; ?>
                        </div>
                        <div class="w-100 m-0"></div>
                        <div class="col-md-6">
                            <label for="password" class="form-label">Nouveau mot de passe</label>
                            <input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" id="password" name="password" required autocomplete="new-password">
                            <?php if (isset($errors['password'])): ?><div class="invalid-feedback"><?= htmlspecialchars($errors['password']) ?></div><?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">Confirmer le nouveau mot de passe</label>
                            <input type="password" class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                            <?php if (isset($errors['confirm_password'])): ?><div class="invalid-feedback"><?= htmlspecialchars($errors['confirm_password']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                        <small class="text-muted">12 caractères minimum, avec une minuscule, une majuscule et un chiffre.</small>
                        <button type="submit" class="btn btn-danger btn-lg-pill">Changer le mot de passe</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
