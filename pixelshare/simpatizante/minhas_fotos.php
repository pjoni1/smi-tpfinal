<?php
// simpatizante/minhas_fotos.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Perfil
requireProfile(['simpatizante', 'administrador']);

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

$errorMsg = '';
$successMsg = '';

// Trata eliminação de fotografia de forma segura (CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $deleteId = (int)$_POST['delete_id'];
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        $errorMsg = "Token de segurança CSRF inválido.";
    } else {
        try {
            // Garante que a foto pertence ao utilizador logado ou que este é administrador
            if (getLoggedInProfile() === 'administrador') {
                $checkStmt = $pdo->prepare("SELECT ficheiro FROM fotos WHERE id = ?");
                $checkStmt->execute([$deleteId]);
            } else {
                $checkStmt = $pdo->prepare("SELECT ficheiro FROM fotos WHERE id = ? AND dono_id = ?");
                $checkStmt->execute([$deleteId, $userId]);
            }
            $photo = $checkStmt->fetch();
            
            if ($photo) {
                // Remove o ficheiro físico da imagem do disco
                $filePath = __DIR__ . '/../uploads/fotos/' . $photo['ficheiro'];
                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
                
                // Remove o registo na BD (CASCADE trata de foto_categorias e tags)
                $deleteStmt = $pdo->prepare("DELETE FROM fotos WHERE id = ?");
                $deleteStmt->execute([$deleteId]);
                
                $successMsg = "Fotografia eliminada permanentemente.";
            } else {
                $errorMsg = "Erro: Fotografia não encontrada ou não tem permissão para a eliminar.";
            }
        } catch (PDOException $e) {
            $errorMsg = "Erro na eliminação: " . $e->getMessage();
        }
    }
}

// Carrega as fotografias do utilizador logado
// Administradores vêem as fotos de todos os utilizadores nesta lista para facilitar a moderação, ou apenas as suas?
// Simpatizantes vêem as suas fotos. Vamos carregar as fotos correspondentes.
if (getLoggedInProfile() === 'administrador') {
    $stmt = $pdo->prepare("
        SELECT f.*, u.username,
        (SELECT GROUP_CONCAT(c.nome SEPARATOR ', ') FROM categorias c JOIN foto_categorias fc ON c.id = fc.categoria_id WHERE fc.foto_id = f.id) AS categorias_list
        FROM fotos f
        JOIN utilizadores u ON f.dono_id = u.id
        ORDER BY f.data_upload DESC
    ");
    $stmt->execute();
} else {
    $stmt = $pdo->prepare("
        SELECT f.*, u.username,
        (SELECT GROUP_CONCAT(c.nome SEPARATOR ', ') FROM categorias c JOIN foto_categorias fc ON c.id = fc.categoria_id WHERE fc.foto_id = f.id) AS categorias_list
        FROM fotos f
        JOIN utilizadores u ON f.dono_id = u.id
        WHERE f.dono_id = ?
        ORDER BY f.data_upload DESC
    ");
    $stmt->execute([$userId]);
}
$myPhotos = $stmt->fetchAll();

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4 justify-content-between align-items-center">
    <div class="col-md-8">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-images text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('my_photos_title', 'A Minha Galeria Pessoal')); ?></h3>
        <p class="text-slate-400 small mb-0"><?php echo htmlspecialchars(__('my_photos_subtitle', 'Modifique os metadados e controle a visibilidade das suas fotos instantaneamente.')); ?></p>
    </div>
    <div class="col-md-4 text-md-end mt-3 mt-md-0">
        <a href="upload.php" class="btn btn-indigo btn-sm me-2"><i class="bi bi-plus-lg me-1"></i>Upload Unitário</a>
        <a href="upload_lote.php" class="btn btn-outline-light btn-sm"><i class="bi bi-file-zip me-1"></i>Upload Lote</a>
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

<!-- Tabela de Fotos -->
<div class="card card-custom border-slate-800 bg-slate-900 shadow-sm overflow-hidden">
    <div class="table-responsive">
        <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.03);">
            <thead>
                <tr class="text-slate-400 border-slate-800" style="font-size: 13px;">
                    <th scope="col" style="width: 100px;"><?php echo htmlspecialchars(__('table_photo', 'Foto')); ?></th>
                    <th scope="col"><?php echo htmlspecialchars(__('table_title', 'Título')); ?></th>
                    <th scope="col">Proprietário</th>
                    <th scope="col">Categorias</th>
                    <th scope="col"><?php echo htmlspecialchars(__('table_visibility', 'Visibilidade')); ?></th>
                    <th scope="col"><?php echo htmlspecialchars(__('table_date', 'Data de Upload')); ?></th>
                    <th scope="col" class="text-end" style="width: 180px;"><?php echo htmlspecialchars(__('table_actions', 'Ações')); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($myPhotos)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-slate-500">
                            <div class="display-6 mb-2"><i class="bi bi-camera-fill"></i></div>
                            <div>Não possui fotografias carregadas. Comece por fazer upload!</div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($myPhotos as $photo): ?>
                        <?php 
                        $photoId = (int)$photo['id'];
                        $title = htmlspecialchars($photo['titulo']);
                        $file = htmlspecialchars($photo['ficheiro']);
                        $author = htmlspecialchars($photo['username']);
                        $cats = htmlspecialchars($photo['categorias_list'] ?? 'Nenhuma');
                        $isPublic = $photo['visibilidade'] === 'publico';
                        $uploadDate = date('d-m-Y H:i', strtotime($photo['data_upload']));
                        ?>
                        <tr class="border-slate-850">
                            <td>
                            <?php if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['mp4', 'webm'])): ?>
                                <video src="../uploads/fotos/<?php echo $file; ?>" muted class="rounded object-fit-cover shadow-sm" style="width: 64px; height: 48px;"></video>
                            <?php else: ?>
                                <img src="../uploads/fotos/<?php echo $file; ?>" alt="<?php echo $title; ?>" class="rounded object-fit-cover shadow-sm" style="width: 64px; height: 48px;">
                            <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold text-white"><?php echo $title; ?></div>
                                <?php if (!empty($photo['latitude']) && !empty($photo['longitude'])): ?>
                                    <span class="badge bg-indigo-950 text-indigo-400 border border-indigo-900 fs-9 py-0.5 mt-1">
                                        <i class="bi bi-geo-alt-fill me-0.5"></i>Geotagged
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="small text-slate-400"><?php echo $author; ?></span>
                            </td>
                            <td>
                                <span class="small text-slate-400 text-truncate d-inline-block" style="max-width: 150px;" title="<?php echo $cats; ?>"><?php echo $cats; ?></span>
                            </td>
                            <td>
                                <!-- Switch de Visibilidade AJAX -->
                                <div class="form-check form-switch">
                                    <input class="form-check-input visibility-toggle" type="checkbox" role="switch" 
                                           id="toggle_<?php echo $photoId; ?>" 
                                           data-photo-id="<?php echo $photoId; ?>" 
                                           <?php echo $isPublic ? 'checked' : ''; ?>>
                                    <label class="form-check-label small text-slate-300" for="toggle_<?php echo $photoId; ?>">
                                        <span id="label_<?php echo $photoId; ?>"><?php echo $isPublic ? __('photo_public', 'Pública') : __('photo_private', 'Privada'); ?></span>
                                    </label>
                                </div>
                            </td>
                            <td>
                                <span class="small text-slate-500"><?php echo $uploadDate; ?></span>
                            </td>
                            <td class="text-end">
                                <a href="editar_foto.php?id=<?php echo $photoId; ?>" class="btn btn-outline-slate text-white border-slate-800 btn-sm me-1" title="Editar Metadados">
                                    <i class="bi bi-pencil-square"></i>
                                </a>
                                <a href="../pages/foto.php?id=<?php echo $photoId; ?>" class="btn btn-outline-slate text-white border-slate-800 btn-sm me-1" title="Ver Detalhe">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <!-- Formulário de Eliminação com Confirmação e CSRF -->
                                <form action="minhas_fotos.php" method="POST" class="d-inline" onsubmit="return confirm('<?php echo htmlspecialchars(__('confirm_delete', 'Deseja realmente eliminar?')); ?>');">
                                    <input type="hidden" name="delete_id" value="<?php echo $photoId; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Eliminar"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- AJAX Visibility Toggler Javascript -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    const switches = document.querySelectorAll(".visibility-toggle");
    
    switches.forEach(sw => {
        sw.addEventListener("change", function() {
            const photoId = this.getAttribute("data-photo-id");
            const isChecked = this.checked;
            const newVisibility = isChecked ? "publico" : "privado";
            const label = document.getElementById("label_" + photoId);
            
            // Desativa temporariamente para evitar cliques repetidos
            this.disabled = true;
            
            // Faz a chamada AJAX à nossa API segura
            fetch("../api/toggle_visibilidade.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: "foto_id=" + photoId + "&visibilidade=" + newVisibility + "&csrf_token=<?php echo $csrfToken; ?>"
            })
            .then(res => res.json())
            .then(data => {
                this.disabled = false;
                if (data && data.success) {
                    label.textContent = newVisibility === "publico" ? "<?php echo __('photo_public', 'Pública'); ?>" : "<?php echo __('photo_private', 'Privada'); ?>";
                } else {
                    // Reverte o estado em caso de falha
                    this.checked = !isChecked;
                    alert("Falha ao atualizar visibilidade: " + (data.message || "Erro desconhecido"));
                }
            })
            .catch(err => {
                this.disabled = false;
                this.checked = !isChecked;
                console.error("Erro AJAX:", err);
                alert("Erro ao estabelecer ligação com o servidor.");
            });
        });
    });
});
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
