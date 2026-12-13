<?php
/** @var array $user */
/** @var string|null $flashOk */
/** @var string|null $flashErr */
?>
<?php if (!empty($flashOk)): ?>
  <div class="alert alert-ok"><?= e($flashOk) ?></div>
<?php endif; ?>
<?php if (!empty($flashErr)): ?>
  <div class="alert alert-err"><?= e($flashErr) ?></div>
<?php endif; ?>

<div class="widgets-grid">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">👤 Perfil (Nome e Foto)</h2>
    </div>
    <form method="POST" action="/?page=settings" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="update_profile">
      <div class="form-group">
        <label>Nome exibido na tela inicial ("Olá, ...")</label>
        <input class="form-control" type="text" name="display_name" value="<?= e($user['display_name']) ?>" required maxlength="100">
      </div>
      <div class="form-group">
        <label>Foto de perfil (JPG, PNG, WEBP ou GIF)</label>
        <input class="form-control" type="file" name="avatar" accept="image/*">
      </div>
      <?php if (!empty($user['avatar_path'])): ?>
        <div class="form-group">
          <label class="checkbox-inline">
            <input type="checkbox" name="remove_avatar" value="1"> Remover foto atual
          </label>
        </div>
      <?php endif; ?>
      <button class="btn btn-primary" type="submit">Salvar perfil</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">🔒 Alterar Senha</h2>
    </div>
    <form method="POST" action="/?page=settings">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="change_password">
      <div class="form-group">
        <label>Senha atual</label>
        <input class="form-control" type="password" name="current_password" required>
      </div>
      <div class="form-group">
        <label>Nova senha (mínimo 6 caracteres)</label>
        <input class="form-control" type="password" name="new_password" required minlength="6">
      </div>
      <div class="form-group">
        <label>Confirmar nova senha</label>
        <input class="form-control" type="password" name="confirm_password" required minlength="6">
      </div>
      <button class="btn btn-primary" type="submit">Atualizar senha</button>
    </form>
  </div>
</div>
