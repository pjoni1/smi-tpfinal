<?php
// administrador/utilizadores.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Perfil: Apenas administrador
requireProfile(['administrador']);

$pdo = getDBConnection();
$translations = getTranslations();
$currentAdminId = getLoggedInUserId();

$errorMsg = '';
$successMsg = '';

// Trata pedidos de alteração POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        $errorMsg = "Token de segurança CSRF inválido.";
    } else {
        // 1. ALTERAR ESTADO ATIVO/INATIVO
        if (isset($_POST['toggle_active_id'])) {
            $targetUserId = (int)$_POST['toggle_active_id'];
            if ($targetUserId === $currentAdminId) {
                $errorMsg = "Não pode desativar a sua própria conta de administrador.";
            } else {
                try {
                    $stmt = $pdo->prepare("UPDATE utilizadores SET ativo = NOT ativo WHERE id = ?");
                    $stmt->execute([$targetUserId]);
                    $successMsg = "Estado de ativação do utilizador alterado com sucesso.";
                } catch (PDOException $e) {
                    $errorMsg = "Erro na base de dados: " . $e->getMessage();
                }
            }
        }
        
        // 2. ALTERAR PERFIL DE ACESSO
        if (isset($_POST['change_profile_id'])) {
            $targetUserId = (int)$_POST['change_profile_id'];
            $newProfile = $_POST['perfil'] ?? '';
            
            if ($targetUserId === $currentAdminId && $newProfile !== 'administrador') {
                $errorMsg = "Não pode alterar o seu próprio perfil de administrador.";
            } elseif (in_array($newProfile, ['administrador', 'simpatizante', 'utilizador'])) {
                try {
                    $stmt = $pdo->prepare("UPDATE utilizadores SET perfil = ? WHERE id = ?");
                    $stmt->execute([$newProfile, $targetUserId]);
                    $successMsg = "Perfil de acesso alterado para '{$newProfile}'.";
                } catch (PDOException $e) {
                    $errorMsg = "Erro na base de dados: " . $e->getMessage();
                }
            }
        }
        
        // 3. ELIMINAR UTILIZADOR
        if (isset($_POST['delete_user_id'])) {
            $targetUserId = (int)$_POST['delete_user_id'];
            if ($targetUserId === $currentAdminId) {
                $errorMsg = "Não pode eliminar a sua própria conta de administrador.";
            } else {
                try {
                    $pdo->beginTransaction();
                    
                    // 1. Carrega todas as fotos do utilizador para apagar fisicamente os ficheiros no disco
                    $photosStmt = $pdo->prepare("SELECT ficheiro FROM fotos WHERE dono_id = ?");
                    $photosStmt->execute([$targetUserId]);
                    $userPhotos = $photosStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                    
                    foreach ($userPhotos as $file) {
                        $filePath = __DIR__ . '/../uploads/fotos/' . $file;
                        if (file_exists($filePath)) {
                            @unlink($filePath);
                        }
                    }
                    
                    // 2. Elimina o utilizador da BD (Cascade limpa fotos e subscrições)
                    $deleteStmt = $pdo->prepare("DELETE FROM utilizadores WHERE id = ?");
                    $deleteStmt->execute([$targetUserId]);
                    
                    $pdo->commit();
                    $successMsg = "Conta de utilizador e todas as fotos associadas foram permanentemente removidas.";
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $errorMsg = "Erro na eliminação: " . $e->getMessage();
                }
            }
        }
    }
}

// Carrega todos os utilizadores
$allUsersStmt = $pdo->query("SELECT * FROM utilizadores ORDER BY data_registo DESC");
$allUsers = $allUsersStmt->fetchAll();

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4 justify-content-between align-items-center">
    <div class="col-md-8">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-people-fill text-indigo-500 me-2"></i>Gestão de Utilizadores</h3>
        <p class="text-slate-400 small mb-0">Controle o estado de ativação, modifique funções e perfis de acesso, ou remova contas de utilizadores.</p>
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

<div class="card card-custom border-slate-800 bg-slate-900 shadow-sm overflow-hidden">
    <div class="table-responsive">
        <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.03);">
            <thead>
                <tr class="text-slate-400 border-slate-800" style="font-size: 13px;">
                    <th scope="col">Nome de Utilizador</th>
                    <th scope="col">Correio Eletrónico</th>
                    <th scope="col">Data de Registo</th>
                    <th scope="col" style="width: 160px;">Função / Perfil</th>
                    <th scope="col">Estado</th>
                    <th scope="col" class="text-end" style="width: 200px;">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allUsers as $u): ?>
                    <?php 
                    $uId = (int)$u['id'];
                    $username = htmlspecialchars($u['username']);
                    $email = htmlspecialchars($u['email']);
                    $profile = $u['perfil'];
                    $isActive = $u['ativo'];
                    $regDate = date('d-m-Y H:i', strtotime($u['data_registo']));
                    $isSelf = ($uId === $currentAdminId);
                    ?>
                    <tr class="border-slate-850">
                        <td class="fw-semibold text-white">
                            <?php echo $username; ?>
                            <?php if ($isSelf): ?>
                                <span class="badge bg-indigo-950 text-indigo-400 border border-indigo-900 fs-9 ms-1">Eu</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="small text-slate-400"><?php echo $email; ?></span></td>
                        <td><span class="small text-slate-500"><?php echo $regDate; ?></span></td>
                        <td>
                            <!-- Formulário de alteração de Perfil de Acesso -->
                            <form action="utilizadores.php" method="POST" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="change_profile_id" value="<?php echo $uId; ?>">
                                <select name="perfil" onchange="this.form.submit()" class="form-select form-select-sm bg-slate-950 border-slate-800 text-slate-300 fs-8" <?php echo $isSelf ? 'disabled' : ''; ?>>
                                    <option value="utilizador" <?php echo $profile === 'utilizador' ? 'selected' : ''; ?>>Utilizador</option>
                                    <option value="simpatizante" <?php echo $profile === 'simpatizante' ? 'selected' : ''; ?>>Simpatizante</option>
                                    <option value="administrador" <?php echo $profile === 'administrador' ? 'selected' : ''; ?>>Administrador</option>
                                </select>
                            </form>
                        </td>
                        <td>
                            <!-- Estado Ativo/Pendente -->
                            <form action="utilizadores.php" method="POST" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                <input type="hidden" name="toggle_active_id" value="<?php echo $uId; ?>">
                                <button type="submit" class="btn btn-xs py-1 border <?php echo $isActive ? 'btn-success-subtle text-success border-success-subtle' : 'btn-danger-subtle text-danger border-danger-subtle'; ?> rounded-pill fs-8 fw-semibold" <?php echo $isSelf ? 'disabled' : ''; ?>>
                                    <?php echo $isActive ? 'Ativo' : 'Pendente'; ?>
                                </button>
                            </form>
                        </td>
                        <td class="text-end">
                            <?php if (!$isSelf): ?>
                                <!-- Formulário de Eliminação -->
                                <form action="utilizadores.php" method="POST" class="d-inline" onsubmit="return confirm('ATENÇÃO: A eliminação é permanente e apagará todas as fotografias associadas a este utilizador. Deseja prosseguir?');">
                                    <input type="hidden" name="delete_user_id" value="<?php echo $uId; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Remover</button>
                                </form>
                            <?php else: ?>
                                <span class="text-slate-650 small">Sem ações</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
