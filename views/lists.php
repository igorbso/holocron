<?php
/** @var PDO $pdo */
/** @var int $uid */
/** @var array $sidebarProjects */

$filterProj = (int)($_GET['project_id'] ?? 0);
$filterSub = (int)($_GET['subproject_id'] ?? 0);

$stSubs = $pdo->prepare('SELECT id, project_id, title FROM subprojects WHERE user_id = ? ORDER BY title');
$stSubs->execute([$uid]);
$allSubs = $stSubs->fetchAll();

$sql = 'SELECT l.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
        FROM lists l
        LEFT JOIN projects p ON p.id = l.project_id
        LEFT JOIN subprojects sp ON sp.id = l.subproject_id
        WHERE l.user_id = ?';
$params = [$uid];
if ($filterProj > 0) {
    $sql .= ' AND l.project_id = ?';
    $params[] = $filterProj;
}
if ($filterSub > 0) {
    $sql .= ' AND l.subproject_id = ?';
    $params[] = $filterSub;
}
$sql .= ' ORDER BY l.created_at DESC';
$st = $pdo->prepare($sql);
$st->execute($params);
$lists = $st->fetchAll();

$itemsByList = [];
if (!empty($lists)) {
    $ids = array_map(fn($x) => (int)$x['id'], $lists);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stItems = $pdo->prepare("SELECT * FROM list_items WHERE list_id IN ({$placeholders}) ORDER BY sort_order ASC, id ASC");
    $stItems->execute($ids);
    foreach ($stItems->fetchAll() as $it) {
        $itemsByList[(int)$it['list_id']][] = $it;
    }
}
?>
<div class="card" style="margin-bottom:16px;">
  <div style="display:flex; justify-content:space-between; align-items:end; gap:12px; flex-wrap:wrap;">
    <form method="GET" action="/" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
      <input type="hidden" name="page" value="lists">
      <div>
        <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Filtrar por Projeto</label>
        <select class="form-control" name="project_id" onchange="this.form.submit()">
          <option value="0">Todos os projetos</option>
          <?php foreach ($sidebarProjects as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $filterProj === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Filtrar por Subprojeto</label>
        <select class="form-control" name="subproject_id" onchange="this.form.submit()">
          <option value="0">Todos os subprojetos</option>
          <?php foreach ($allSubs as $sp): ?>
            <?php if ($filterProj === 0 || (int)$sp['project_id'] === $filterProj): ?>
              <option value="<?= (int)$sp['id'] ?>" <?= $filterSub === (int)$sp['id'] ? 'selected' : '' ?>><?= e($sp['title']) ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </div>
      <a class="btn" href="/?page=lists">Limpar</a>
    </form>
    <button type="button" class="btn btn-primary" onclick="openListModal()">+ Nova lista</button>
  </div>
</div>

<?php if (empty($lists)): ?>
  <div class="card empty-state">Nenhuma lista encontrada. Crie sua primeira lista em bullet points!</div>
<?php else: ?>
  <div class="lists-grid">
    <?php foreach ($lists as $ls): ?>
      <div class="card">
        <div class="card-header">
          <div>
            <h3 class="card-title"><?= e($ls['title']) ?></h3>
            <?php if ($ls['project_title']): ?>
              <span class="badge" style="margin-top:4px;"><?= e($ls['project_title']) ?><?= $ls['subproject_title'] ? ' / ' . e($ls['subproject_title']) : '' ?></span>
            <?php endif; ?>
          </div>
          <button type="button" class="btn btn-sm btn-danger" onclick="deleteList(<?= (int)$ls['id'] ?>)">✕</button>
        </div>
        <?php if (!empty($ls['description'])): ?>
          <p class="muted" style="margin:0 0 8px; font-size:13px;"><?= e($ls['description']) ?></p>
        <?php endif; ?>

        <ul class="bullet-list" style="list-style:none; padding-left:0;" id="listBullets-<?= (int)$ls['id'] ?>">
          <?php foreach ($itemsByList[(int)$ls['id']] ?? [] as $it): ?>
            <li>
              <div class="bullet-row">
                <label style="display:flex; gap:8px; align-items:center; flex:1; cursor:pointer;">
                  <input type="checkbox" class="check-box" <?= !empty($it['is_done']) ? 'checked' : '' ?> onchange="toggleListItem(<?= (int)$it['id'] ?>)">
                  <span style="<?= !empty($it['is_done']) ? 'text-decoration:line-through; opacity:.6;' : '' ?>"><?= e($it['content']) ?></span>
                </label>
                <span style="display:flex; gap:2px;">
                  <button type="button" class="btn btn-sm btn-icon" style="border:none;" onclick="editListItem(<?= (int)$it['id'] ?>, <?= e(json_encode($it['content'])) ?>)" title="Editar">✎</button>
                  <button type="button" class="btn btn-sm btn-icon" style="border:none;" onclick="deleteListItem(<?= (int)$it['id'] ?>)" title="Remover">✕</button>
                </span>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>

        <form onsubmit="return addListItem(event, <?= (int)$ls['id'] ?>)" style="display:flex; gap:6px; margin-top:12px;">
          <input class="form-control" type="text" placeholder="Adicionar tópico..." required>
          <button class="btn btn-primary btn-sm" type="submit">+</button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
