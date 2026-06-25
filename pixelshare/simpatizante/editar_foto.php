<?php
// simpatizante/editar_foto.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';

// Proteção de Perfil
requireProfile(['simpatizante', 'administrador']);

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

$photoId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$errorMsg = '';
$successMsg = '';

// 1. Carrega os metadados da foto
$stmt = $pdo->prepare("SELECT * FROM fotos WHERE id = ?");
$stmt->execute([$photoId]);
$photo = $stmt->fetch();

if (!$photo) {
    header("Location: minhas_fotos.php");
    exit();
}

// 2. Proteção: Garante que apenas o dono ou o administrador podem editar a foto
if (getLoggedInProfile() !== 'administrador' && (int)$photo['dono_id'] !== $userId) {
    http_response_code(403);
    die("Acesso Negado: Não tem permissão para editar esta fotografia.");
}

// 3. Carrega todas as categorias
$catsStmt = $pdo->query("SELECT * FROM categorias ORDER BY tipo ASC, nome ASC");
$allCategories = $catsStmt->fetchAll();

// 4. Carrega as categorias ativas desta foto
$activeCatsStmt = $pdo->prepare("SELECT categoria_id FROM foto_categorias WHERE foto_id = ?");
$activeCatsStmt->execute([$photoId]);
$activeCats = $activeCatsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

// 5. Carrega as tags desta foto
$tagsStmt = $pdo->prepare("SELECT tag FROM tags WHERE foto_id = ?");
$tagsStmt->execute([$photoId]);
$activeTags = $tagsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
$tagsString = implode(', ', $activeTags);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['titulo'] ?? '');
    $desc = trim($_POST['descricao'] ?? '');
    $visibility = $_POST['visibilidade'] ?? 'publico';
    $selectedCats = $_POST['categorias'] ?? [];
    $tagsInput = trim($_POST['tags'] ?? '');
    
    $lat = ($_POST['latitude'] !== '') ? (float)$_POST['latitude'] : null;
    $lon = ($_POST['longitude'] !== '') ? (float)$_POST['longitude'] : null;
    
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validações
    $errors = validateField('titulo', $title);
    
    if (!verifyCSRFToken($csrfToken)) {
        $errors[] = "Token de segurança CSRF inválido.";
    }
    
    if ($lat !== null && ($lat < -90 || $lat > 90)) {
        $errors[] = "A latitude deve estar entre -90 e 90 graus.";
    }
    if ($lon !== null && ($lon < -180 || $lon > 180)) {
        $errors[] = "A longitude deve estar entre -180 e 180 graus.";
    }
    
    if (!empty($errors)) {
        $errorMsg = implode('<br>', $errors);
    } else {
        try {
            $pdo->beginTransaction();
            
            // 1. Atualiza dados da foto
            $updateStmt = $pdo->prepare("
                UPDATE fotos 
                SET titulo = ?, descricao = ?, visibilidade = ?, latitude = ?, longitude = ? 
                WHERE id = ?
            ");
            $updateStmt->execute([$title, $desc, $visibility, $lat, $lon, $photoId]);
            
            // 2. Atualiza categorias associadas
            $delCats = $pdo->prepare("DELETE FROM foto_categorias WHERE foto_id = ?");
            $delCats->execute([$photoId]);
            
            if (!empty($selectedCats)) {
                $insCat = $pdo->prepare("INSERT INTO foto_categorias (foto_id, categoria_id) VALUES (?, ?)");
                foreach ($selectedCats as $catId) {
                    $insCat->execute([$photoId, (int)$catId]);
                }
            }
            
            // 3. Atualiza tags associadas
            $delTags = $pdo->prepare("DELETE FROM tags WHERE foto_id = ?");
            $delTags->execute([$photoId]);
            
            if (!empty($tagsInput)) {
                $tagsArray = array_map('trim', explode(',', $tagsInput));
                $tagsArray = array_filter($tagsArray);
                
                $insTag = $pdo->prepare("INSERT INTO tags (foto_id, tag) VALUES (?, ?)");
                foreach ($tagsArray as $tag) {
                    $insTag->execute([$photoId, $tag]);
                }
            }
            
            $pdo->commit();
            $successMsg = "Metadados da fotografia atualizados com sucesso!";
            
            // Atualiza os dados locais de renderização do formulário
            $photo['titulo'] = $title;
            $photo['descricao'] = $desc;
            $photo['visibilidade'] = $visibility;
            $photo['latitude'] = $lat;
            $photo['longitude'] = $lon;
            $activeCats = $selectedCats;
            $tagsString = $tagsInput;
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errorMsg = "Erro ao gravar metadados: " . $e->getMessage();
        }
    }
}

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-7">
        <div class="card card-custom border-slate-800 shadow-lg">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-white mb-2"><i class="bi bi-pencil-square text-indigo-500 me-2"></i>Editar Metadados</h3>
                    <p class="text-slate-400 small">Atualize o título, descrição, categorias associadas e coordenadas geográficas da foto.</p>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <div class="small"><?php echo $errorMsg; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMsg)): ?>
                    <div class="alert alert-success text-center mb-4" role="alert">
                        <div><?php echo $successMsg; ?></div>
                    </div>
                <?php endif; ?>

                <form action="editar_foto.php?id=<?php echo $photoId; ?>" method="POST" class="needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                    
                    <div class="text-center mb-4 bg-black py-2 rounded">
                        <?php if (in_array(strtolower(pathinfo($photo['ficheiro'], PATHINFO_EXTENSION)), ['mp4', 'webm'])): ?>
                            <video src="../uploads/fotos/<?php echo htmlspecialchars($photo['ficheiro']); ?>" controls class="img-fluid rounded" style="max-height: 180px;"></video>
                        <?php else: ?>
                            <img src="../uploads/fotos/<?php echo htmlspecialchars($photo['ficheiro']); ?>" alt="<?php echo htmlspecialchars($photo['titulo']); ?>" class="img-fluid rounded" style="max-height: 180px;">
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="titulo" class="form-label text-slate-300"><?php echo htmlspecialchars(__('photo_title', 'Título da Fotografia')); ?></label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="titulo" name="titulo" value="<?php echo htmlspecialchars($photo['titulo']); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="descricao" class="form-label text-slate-300"><?php echo htmlspecialchars(__('photo_description', 'Descrição')); ?></label>
                        <textarea class="form-control bg-slate-950 border-slate-800 text-white" id="descricao" name="descricao" rows="3"><?php echo htmlspecialchars($photo['descricao'] ?? ''); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label text-slate-300 d-block"><?php echo htmlspecialchars(__('photo_visibility', 'Visibilidade')); ?></label>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input text-indigo-500" type="radio" name="visibilidade" id="vis_publico" value="publico" <?php echo $photo['visibilidade'] === 'publico' ? 'checked' : ''; ?>>
                            <label class="form-check-label text-slate-300" for="vis_publico"><?php echo htmlspecialchars(__('photo_public', 'Pública')); ?></label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input text-indigo-500" type="radio" name="visibilidade" id="vis_privado" value="privado" <?php echo $photo['visibilidade'] === 'privado' ? 'checked' : ''; ?>>
                            <label class="form-check-label text-slate-300" for="vis_privado"><?php echo htmlspecialchars(__('photo_private', 'Privada')); ?></label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label text-slate-300 d-block"><?php echo htmlspecialchars(__('photo_categories', 'Categorias')); ?></label>
                        <div class="row g-2 overflow-y-auto max-h-150 p-2 border border-slate-850 bg-slate-950 rounded">
                            <?php foreach ($allCategories as $cat): ?>
                                <div class="col-sm-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="categorias[]" value="<?php echo (int)$cat['id']; ?>" id="cat_<?php echo $cat['id']; ?>" <?php echo in_array($cat['id'], $activeCats) ? 'checked' : ''; ?>>
                                        <label class="form-check-label text-slate-300 text-truncate fs-7" for="cat_<?php echo $cat['id']; ?>" title="<?php echo htmlspecialchars($cat['nome']); ?>">
                                            <?php echo htmlspecialchars($cat['nome']); ?> 
                                            <span class="text-slate-500 font-monospace fs-8">(<?php echo $cat['tipo'] === 'principal' ? 'P' : 'S'; ?>)</span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="tags" class="form-label text-slate-300"><?php echo htmlspecialchars(__('photo_tags', 'Tags')); ?></label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="tags" name="tags" value="<?php echo htmlspecialchars($tagsString); ?>" placeholder="viagem, ferias, verao">
                    </div>

                    <!-- Geotagging Manual -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <label class="form-label text-slate-300 d-block fw-semibold mb-2"><i class="bi bi-geo-alt me-1 text-indigo-500"></i>Geolocalização Manual</label>
                        </div>
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label for="latitude" class="form-label text-slate-400 small">Latitude (graus)</label>
                            <input type="number" step="any" class="form-control bg-slate-950 border-slate-800 text-white" id="latitude" name="latitude" value="<?php echo htmlspecialchars($photo['latitude'] ?? ''); ?>" placeholder="Ex: 38.71667">
                        </div>
                        <div class="col-md-6">
                            <label for="longitude" class="form-label text-slate-400 small">Longitude (graus)</label>
                            <input type="number" step="any" class="form-control bg-slate-950 border-slate-800 text-white" id="longitude" name="longitude" value="<?php echo htmlspecialchars($photo['longitude'] ?? ''); ?>" placeholder="Ex: -9.13333">
                        </div>
                        <div class="form-text text-slate-500 small mt-2 px-3">Deixe estes campos em branco se não pretender exibir a fotografia no mapa.</div>
                    </div>

                    <div class="d-grid gap-2 mt-4">
                        <button type="submit" class="btn btn-indigo py-2 fw-semibold"><i class="bi bi-save me-2"></i>Guardar Alterações</button>
                        <a href="minhas_fotos.php" class="btn btn-outline-slate text-white border-slate-800">Voltar à Galeria</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
