<?php
// simpatizante/categorias_sec.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';

// Proteção de Perfil
requireProfile(['simpatizante', 'administrador']);

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

$errorMsg = '';
$successMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $catName = trim($_POST['nome'] ?? '');
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        $errorMsg = "Token de segurança CSRF inválido.";
    } elseif ($catName === '') {
        $errorMsg = "O nome da categoria secundária é obrigatório.";
    } elseif (mb_strlen($catName) > 100) {
        $errorMsg = "O nome da categoria não pode exceder 100 caracteres.";
    } else {
        try {
            // Verifica se a categoria já existe (principal ou secundária)
            $checkStmt = $pdo->prepare("SELECT id FROM categorias WHERE LOWER(nome) = LOWER(?)");
            $checkStmt->execute([$catName]);
            if ($checkStmt->fetch()) {
                $errorMsg = "Já existe uma categoria registada com este nome.";
            } else {
                // Insere categoria secundária associada ao utilizador atual
                $insertStmt = $pdo->prepare("INSERT INTO categorias (nome, tipo, criador_id) VALUES (?, 'secundaria', ?)");
                $insertStmt->execute([$catName, $userId]);
                
                $successMsg = "Categoria secundária '<strong>" . htmlspecialchars($catName) . "</strong>' criada com sucesso!";
            }
        } catch (PDOException $e) {
            $errorMsg = "Erro ao criar categoria: " . $e->getMessage();
        }
    }
}

// Carrega as categorias secundárias criadas pelo utilizador logado (ou todas se for administrador)
if (getLoggedInProfile() === 'administrador') {
    $stmt = $pdo->prepare("
        SELECT c.*, u.username AS criador_nome 
        FROM categorias c 
        LEFT JOIN utilizadores u ON c.criador_id = u.id 
        WHERE c.tipo = 'secundaria' 
        ORDER BY c.nome ASC
    ");
    $stmt->execute();
} else {
    $stmt = $pdo->prepare("
        SELECT c.*, u.username AS criador_nome 
        FROM categorias c 
        LEFT JOIN utilizadores u ON c.criador_id = u.id 
        WHERE c.tipo = 'secundaria' AND c.criador_id = ? 
        ORDER BY c.nome ASC
    ");
    $stmt->execute([$userId]);
}
$secCategories = $stmt->fetchAll();

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <!-- Formulário de Criação (Esquerda) -->
    <div class="col-md-5">
        <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4">
            <h5 class="fw-bold text-white mb-3"><i class="bi bi-tag-fill text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('cat_sec_create', 'Criar Categoria Secundária')); ?></h5>
            
            <?php if (!empty($errorMsg)): ?>
                <div class="alert alert-danger alert-dismissible fade show small" role="alert">
                    <div><?php echo $errorMsg; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMsg)): ?>
                <div class="alert alert-success alert-dismissible fade show small" role="alert">
                    <div><?php echo $successMsg; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form action="categorias_sec.php" method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                
                <div class="mb-3">
                    <label for="nome" class="form-label text-slate-300"><?php echo htmlspecialchars(__('cat_sec_name', 'Nome da Categoria')); ?></label>
                    <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="nome" name="nome" placeholder="Ex: Macro, Astrofotografia" required>
                    <div class="form-text text-slate-500 small">Utilize um nome curto e expressivo para descrever o tema da imagem.</div>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-indigo py-2 fw-semibold"><i class="bi bi-plus-lg me-1"></i><?php echo htmlspecialchars(__('cat_sec_btn', 'Criar Categoria')); ?></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Lista de Categorias Criadas (Direita) -->
    <div class="col-md-7">
        <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4 h-100">
            <h5 class="fw-bold text-white mb-3"><i class="bi bi-list-ul text-indigo-500 me-2"></i>As Minhas Categorias Secundárias</h5>
            
            <div class="table-responsive">
                <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent;">
                    <thead>
                        <tr class="text-slate-400 border-slate-800 fs-7">
                            <th scope="col">Nome da Categoria</th>
                            <th scope="col">Criador</th>
                            <th scope="col" class="text-end">Tipo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($secCategories)): ?>
                            <tr>
                                <td colspan="3" class="text-center py-4 text-slate-500 small">
                                    Não possui nenhuma categoria secundária criada ainda.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($secCategories as $cat): ?>
                                <tr class="border-slate-850 fs-7">
                                    <td class="fw-semibold text-white"><?php echo htmlspecialchars($cat['nome']); ?></td>
                                    <td><span class="text-slate-400"><?php echo htmlspecialchars($cat['criador_nome'] ?? 'Sistema'); ?></span></td>
                                    <td class="text-end"><span class="badge bg-slate-800 text-indigo-300">Secundária</span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
