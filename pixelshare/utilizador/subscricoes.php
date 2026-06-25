<?php
// utilizador/subscricoes.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Login: Qualquer utilizador autenticado
requireLogin();

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

$errorMsg = '';
$successMsg = '';

// Trata pedidos de Subscrição / Cancelamento
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $catId = (int)($_POST['categoria_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        $errorMsg = "Token de segurança CSRF inválido.";
    } elseif ($catId > 0) {
        try {
            if ($action === 'subscribe') {
                $stmt = $pdo->prepare("INSERT IGNORE INTO subscricoes (utilizador_id, categoria_id) VALUES (?, ?)");
                $stmt->execute([$userId, $catId]);
                $successMsg = "Categoria subscrita! Receberá notificações por e-mail para novas publicações nesta categoria.";
            } elseif ($action === 'unsubscribe') {
                $stmt = $pdo->prepare("DELETE FROM subscricoes WHERE utilizador_id = ? AND categoria_id = ?");
                $stmt->execute([$userId, $catId]);
                $successMsg = "Subscrição cancelada com sucesso.";
            }
        } catch (PDOException $e) {
            $errorMsg = "Erro na subscrição: " . $e->getMessage();
        }
    }
}

// Carrega todas as categorias
$allCatsStmt = $pdo->query("
    SELECT c.*, u.username AS criador_nome 
    FROM categorias c 
    LEFT JOIN utilizadores u ON c.criador_id = u.id 
    ORDER BY c.tipo ASC, c.nome ASC
");
$allCategories = $allCatsStmt->fetchAll();

// Carrega as subscrições do utilizador
$mySubsStmt = $pdo->prepare("SELECT categoria_id FROM subscricoes WHERE utilizador_id = ?");
$mySubsStmt->execute([$userId]);
$mySubIds = $mySubsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-md-8">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-bell-fill text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('sub_title', 'As Minhas Subscrições')); ?></h3>
        <p class="text-slate-400 small mb-0"><?php echo htmlspecialchars(__('sub_help', 'Subscreva as categorias para receber alertas por e-mail sempre que uma nova foto pública for adicionada.')); ?></p>
    </div>
</div>

<?php if (!empty($errorMsg)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <div class="small"><?php echo $errorMsg; ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (!empty($successMsg)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <div class="small"><?php echo $successMsg; ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <?php if (empty($allCategories)): ?>
        <div class="col-12 text-center py-5 card card-custom border-slate-800 bg-slate-900">
            <p class="text-slate-500 mb-0">Nenhuma categoria configurada no sistema de momento.</p>
        </div>
    <?php else: ?>
        <?php foreach ($allCategories as $cat): ?>
            <?php 
            $catId = (int)$cat['id'];
            $name = htmlspecialchars($cat['nome']);
            $isSubscribed = in_array($catId, $mySubIds);
            $type = $cat['tipo'];
            $creator = htmlspecialchars($cat['criador_nome'] ?? 'Sistema');
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="card card-custom h-100 border-slate-800 bg-slate-900 p-3 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="badge <?php echo $type === 'principal' ? 'bg-indigo-950 text-indigo-400 border border-indigo-900' : 'bg-slate-800 text-slate-300'; ?> fs-8">
                                <i class="bi bi-tag-fill me-1"></i><?php echo $type === 'principal' ? 'Principal' : 'Secundária'; ?>
                            </span>
                            <span class="fs-9 text-slate-500">Por: <?php echo $creator; ?></span>
                        </div>
                        <h5 class="fw-bold text-white mb-2"><?php echo $name; ?></h5>
                        <p class="text-slate-400 small mb-3">Receba notificações de fotos associadas a <?php echo $name; ?>.</p>
                    </div>

                    <div>
                        <form action="subscricoes.php" method="POST" class="d-grid">
                            <input type="hidden" name="categoria_id" value="<?php echo $catId; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                            
                            <?php if ($isSubscribed): ?>
                                <input type="hidden" name="action" value="unsubscribe">
                                <button type="submit" class="btn btn-success btn-sm d-flex align-items-center justify-content-center gap-1">
                                    <i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars(__('sub_btn_unsubscribe', 'Subscrito (Cancelar)')); ?>
                                </button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="subscribe">
                                <button type="submit" class="btn btn-outline-slate text-white border-slate-800 btn-sm d-flex align-items-center justify-content-center gap-1">
                                    <i class="bi bi-bell"></i> <?php echo htmlspecialchars(__('sub_btn_subscribe', 'Subscrever')); ?>
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
