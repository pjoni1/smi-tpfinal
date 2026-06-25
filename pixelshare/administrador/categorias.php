<?php
// administrador/categorias.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Perfil: Apenas administrador
requireProfile(['administrador']);

$pdo = getDBConnection();
$translations = getTranslations();

$errorMsg = '';
$successMsg = '';

// Trata pedidos POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        $errorMsg = "Token de segurança CSRF inválido.";
    } else {
        // 1. CRIAR NOVA CATEGORIA PRINCIPAL
        if (isset($_POST['nome'])) {
            $catName = trim($_POST['nome']);
            
            if ($catName === '') {
                $errorMsg = "O nome da categoria é obrigatório.";
            } elseif (mb_strlen($catName) > 100) {
                $errorMsg = "O nome não pode exceder 100 caracteres.";
            } else {
                try {
                    // Verifica se já existe
                    $check = $pdo->prepare("SELECT id FROM categorias WHERE LOWER(nome) = LOWER(?)");
                    $check->execute([$catName]);
                    if ($check->fetch()) {
                        $errorMsg = "Já existe uma categoria registada com este nome.";
                    } else {
                        $insert = $pdo->prepare("INSERT INTO categorias (nome, tipo, criador_id) VALUES (?, 'principal', NULL)");
                        $insert->execute([$catName]);
                        $successMsg = "Categoria principal '<strong>" . htmlspecialchars($catName) . "</strong>' criada com sucesso!";
                    }
                } catch (PDOException $e) {
                    $errorMsg = "Erro ao gravar: " . $e->getMessage();
                }
            }
        }
        
        // 2. ELIMINAR CATEGORIA (PRINCIPAL OU SECUNDÁRIA)
        if (isset($_POST['delete_cat_id'])) {
            $delId = (int)$_POST['delete_cat_id'];
            try {
                $delete = $pdo->prepare("DELETE FROM categorias WHERE id = ?");
                $delete->execute([$delId]);
                $successMsg = "Categoria eliminada permanentemente. Todas as subscrições e ligações a fotos foram removidas.";
            } catch (PDOException $e) {
                $errorMsg = "Erro na eliminação: " . $e->getMessage();
            }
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

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4 justify-content-between align-items-center">
    <div class="col-md-8">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-grid-fill text-indigo-500 me-2"></i>Gestão de Categorias</h3>
        <p class="text-slate-400 small mb-0">Adicione novas categorias principais ou apague as existentes (principais e secundárias).</p>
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
    <!-- Criar Categoria Principal (Esquerda) -->
    <div class="col-md-5">
        <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4">
            <h5 class="fw-bold text-white mb-3"><i class="bi bi-folder-plus text-indigo-500 me-2"></i>Criar Categoria Principal</h5>
            
            <form action="categorias.php" method="POST" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                
                <div class="mb-3">
                    <label for="nome" class="form-label text-slate-300">Nome da Categoria</label>
                    <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="nome" name="nome" placeholder="Ex: Macro, Abstrato" required>
                    <div class="form-text text-slate-500 small">Utilize um nome curto. As categorias criadas por administradores são marcadas como Principais e ficam visíveis para todos.</div>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-indigo py-2 fw-semibold"><i class="bi bi-plus-lg me-1"></i>Criar Categoria</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Lista de Categorias Ativas (Direita) -->
    <div class="col-md-7">
        <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4 h-100">
            <h5 class="fw-bold text-white mb-3"><i class="bi bi-list-ul text-indigo-500 me-2"></i>Categorias Registadas</h5>
            
            <div class="table-responsive">
                <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent; font-size: 13px;">
                    <thead>
                        <tr class="text-slate-400 border-slate-800">
                            <th scope="col">Nome</th>
                            <th scope="col">Tipo</th>
                            <th scope="col">Criador</th>
                            <th scope="col" class="text-end" style="width: 120px;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allCategories as $cat): ?>
                            <?php 
                            $catId = (int)$cat['id'];
                            $name = htmlspecialchars($cat['nome']);
                            $type = $cat['tipo'];
                            $creator = htmlspecialchars($cat['criador_nome'] ?? 'Sistema (Admin)');
                            ?>
                            <tr class="border-slate-850">
                                <td class="fw-semibold text-white"><?php echo $name; ?></td>
                                <td>
                                    <?php if ($type === 'principal'): ?>
                                        <span class="badge bg-indigo-950 text-indigo-400 border border-indigo-900 fs-9">Principal</span>
                                    <?php else: ?>
                                        <span class="badge bg-slate-850 text-slate-400 fs-9">Secundária</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-slate-400"><?php echo $creator; ?></td>
                                <td class="text-end">
                                    <form action="categorias.php" method="POST" class="d-inline" onsubmit="return confirm('ATENÇÃO: A eliminação desta categoria apagará todas as associações a fotos e subscrições correspondentes. Eliminar?');">
                                        <input type="hidden" name="delete_cat_id" value="<?php echo $catId; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-xs py-1 px-2" title="Eliminar"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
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
