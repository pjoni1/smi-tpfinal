<?php
// simpatizante/upload.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';

// Proteção de Perfil: Apenas simpatizante e administrador
requireProfile(['simpatizante', 'administrador']);

require_once __DIR__ . '/../includes/mail.php';

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

// 1. Carrega todas as categorias para preenchimento do formulário
$catsStmt = $pdo->query("SELECT * FROM categorias ORDER BY tipo ASC, nome ASC");
$allCategories = $catsStmt->fetchAll();

$errorMsg = '';
$successMsg = '';

/**
 * Função para converter coordenadas GPS EXIF fracionárias para Decimal Degrees
 */
function getGPSDecimal($gps, $ref) {
    if (empty($gps) || empty($ref)) return null;
    
    $parts = array_map(function($part) {
        $p = explode('/', $part);
        if (count($p) === 2 && (float)$p[1] !== 0) {
            return (float)$p[0] / (float)$p[1];
        }
        return (float)$part;
    }, $gps);
    
    if (count($parts) !== 3) return null;
    
    $degrees = $parts[0];
    $minutes = $parts[1];
    $seconds = $parts[2];
    
    $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);
    
    if ($ref === 'S' || $ref === 'W') {
        $decimal *= -1;
    }
    return $decimal;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['titulo'] ?? '');
    $desc = trim($_POST['descricao'] ?? '');
    $visibility = $_POST['visibilidade'] ?? 'publico';
    $selectedCats = $_POST['categorias'] ?? [];
    $tagsInput = trim($_POST['tags'] ?? '');
    
    // Validação
    $titleErrors = validateField('titulo', $title);
    
    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        $titleErrors[] = "Por favor, selecione um ficheiro de imagem válido.";
    }
    
    if (!empty($titleErrors)) {
        $errorMsg = implode('<br>', $titleErrors);
    } else {
        $file = $_FILES['foto'];
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm'];
        
        if (!in_array($file['type'], $allowedTypes)) {
            $errorMsg = "Apenas imagens (JPG, PNG, GIF, WEBP) e vídeos (MP4, WEBM) são permitidos.";
        } else {
            // Define o nome de ficheiro único para evitar colisões
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            if (empty($extension)) {
                $typeToExt = [
                    'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
                    'video/mp4' => 'mp4', 'video/webm' => 'webm'
                ];
                $extension = $typeToExt[$file['type']] ?? 'jpg';
            }
            
            $uniqueName = bin2hex(random_bytes(16)) . '.' . strtolower($extension);
            $uploadPath = __DIR__ . '/../uploads/fotos/' . $uniqueName;
            
            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                $lat = null;
                $lon = null;
                
                // Extrai dados EXIF apenas se for imagem
                if (strpos($file['type'], 'image/') === 0) {
                    $exif = @exif_read_data($uploadPath);
                    if ($exif) {
                        if (!empty($exif['GPSLatitude']) && !empty($exif['GPSLatitudeRef']) && !empty($exif['GPSLongitude']) && !empty($exif['GPSLongitudeRef'])) {
                            $lat = getGPSDecimal($exif['GPSLatitude'], $exif['GPSLatitudeRef']);
                            $lon = getGPSDecimal($exif['GPSLongitude'], $exif['GPSLongitudeRef']);
                        }
                    }
                }
                
                try {
                    $pdo->beginTransaction();
                    
                    // Insere foto na Base de Dados
                    $stmt = $pdo->prepare("
                        INSERT INTO fotos (titulo, descricao, ficheiro, visibilidade, dono_id, latitude, longitude) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$title, $desc, $uniqueName, $visibility, $userId, $lat, $lon]);
                    $photoId = $pdo->lastInsertId();
                    
                    // Insere categorias associadas
                    if (!empty($selectedCats)) {
                        $catStmt = $pdo->prepare("INSERT INTO foto_categorias (foto_id, categoria_id) VALUES (?, ?)");
                        foreach ($selectedCats as $catId) {
                            $catStmt->execute([$photoId, (int)$catId]);
                        }
                    }
                    
                    // Insere tags associadas
                    if (!empty($tagsInput)) {
                        $tagsArray = array_map('trim', explode(',', $tagsInput));
                        $tagsArray = array_filter($tagsArray); // remove vazias
                        
                        $tagStmt = $pdo->prepare("INSERT INTO tags (foto_id, tag) VALUES (?, ?)");
                        foreach ($tagsArray as $tag) {
                            $tagStmt->execute([$photoId, $tag]);
                        }
                    }
                    
                    $pdo->commit();
                    $successMsg = __('upload_success', 'Fotografia carregada com sucesso!');
                    
                    // ----------------------------------------------------
                    // SUBSCRICÕES: Dispara e-mail para utilizadores subscritos
                    // ----------------------------------------------------
                    if ($visibility === 'publico' && !empty($selectedCats)) {
                        // Carrega configurações de e-mail do admin
                        $stmtConfig = $pdo->query("SELECT chave, valor FROM configuracoes");
                        $configs = $stmtConfig->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
                        
                        // Encontra todos os utilizadores subscritos a alguma destas categorias
                        $catPlaceholders = implode(',', array_fill(0, count($selectedCats), '?'));
                        $notifyStmt = $pdo->prepare("
                            SELECT DISTINCT u.email, u.username, c.nome AS categoria_nome 
                            FROM subscricoes s 
                            JOIN utilizadores u ON s.utilizador_id = u.id 
                            JOIN categorias c ON s.categoria_id = c.id
                            WHERE s.categoria_id IN ($catPlaceholders) AND u.ativo = 1 AND u.id != ?
                        ");
                        
                        $notifyParams = array_merge($selectedCats, [$userId]);
                        $notifyStmt->execute($notifyParams);
                        $subscribers = $notifyStmt->fetchAll();
                        
                        foreach ($subscribers as $sub) {
                            $mailSubject = 'Nova foto adicionada em: ' . $sub['categoria_nome'];
                            $photoLink = getBaseURL() . "pages/foto.php?id=" . $photoId;
                            $mailBody = "Olá {$sub['username']},\n\nUma nova fotografia pública foi adicionada na categoria '{$sub['categoria_nome']}' que subscreveu!\n\n"
                                      . "Título: {$title}\nLink para visualizar: {$photoLink}\n\nAté breve!\nPixelShare Team";
                            
                            $err = '';
                            sendSystemEmail($sub['email'], $sub['username'], $mailSubject, $mailBody, $err);
                        }
                    }
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $errorMsg = "Erro ao gravar na Base de Dados: " . $e->getMessage();
                }
            } else {
                $errorMsg = "Falha ao mover a imagem para o diretório de destino.";
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-7">
        <div class="card card-custom border-slate-800 shadow-lg">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-white mb-2"><i class="bi bi-cloud-arrow-up text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('upload_title', 'Carregar Conteúdo')); ?></h3>
                    <p class="text-slate-400 small">Envie uma imagem ou vídeo. Os metadados EXIF e localização serão extraídos automaticamente para imagens.</p>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <div class="small"><?php echo $errorMsg; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMsg)): ?>
                    <div class="alert alert-success text-center" role="alert">
                        <div><?php echo $successMsg; ?></div>
                    </div>
                    <div class="d-grid gap-2 mt-4">
                        <a href="minhas_fotos.php" class="btn btn-indigo"><?php echo htmlspecialchars(__('nav_my_photos', 'Ir para Minhas Fotos')); ?></a>
                        <a href="upload.php" class="btn btn-outline-light">Carregar Outra Foto</a>
                    </div>
                <?php else: ?>

                    <form action="upload.php" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                        <div class="mb-3">
                            <label for="foto" class="form-label text-slate-300"><?php echo htmlspecialchars(__('upload_file', 'Ficheiro de Imagem ou Vídeo')); ?></label>
                            <input class="form-control bg-slate-950 border-slate-800 text-white" type="file" id="foto" name="foto" accept="image/*,video/mp4,video/webm" required>
                            <div class="form-text text-slate-500 small">Tipos suportados: JPG, PNG, GIF, WEBP, MP4, WEBM. Tamanho máximo recomendado: 10MB (Imagens) / 50MB (Vídeos).</div>
                        </div>

                        <div class="mb-3">
                            <label for="titulo" class="form-label text-slate-300"><?php echo htmlspecialchars(__('photo_title', 'Título da Fotografia')); ?></label>
                            <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="titulo" name="titulo" required>
                        </div>

                        <div class="mb-3">
                            <label for="descricao" class="form-label text-slate-300"><?php echo htmlspecialchars(__('photo_description', 'Descrição')); ?></label>
                            <textarea class="form-control bg-slate-950 border-slate-800 text-white" id="descricao" name="descricao" rows="3"></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-slate-300 d-block"><?php echo htmlspecialchars(__('photo_visibility', 'Visibilidade')); ?></label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input text-indigo-500" type="radio" name="visibilidade" id="vis_publico" value="publico" checked>
                                <label class="form-check-label text-slate-300" for="vis_publico"><?php echo htmlspecialchars(__('photo_public', 'Pública')); ?></label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input text-indigo-500" type="radio" name="visibilidade" id="vis_privado" value="privado">
                                <label class="form-check-label text-slate-300" for="vis_privado"><?php echo htmlspecialchars(__('photo_private', 'Privada')); ?></label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-slate-300 d-block"><?php echo htmlspecialchars(__('photo_categories', 'Associar Categorias')); ?></label>
                            <div class="row g-2 overflow-y-auto max-h-150 p-2 border border-slate-850 bg-slate-950 rounded">
                                <?php foreach ($allCategories as $cat): ?>
                                    <div class="col-sm-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="categorias[]" value="<?php echo (int)$cat['id']; ?>" id="cat_<?php echo $cat['id']; ?>">
                                            <label class="form-check-label text-slate-300 text-truncate fs-7" for="cat_<?php echo $cat['id']; ?>" title="<?php echo htmlspecialchars($cat['nome']); ?>">
                                                <?php echo htmlspecialchars($cat['nome']); ?> 
                                                <span class="text-slate-500 font-monospace fs-8">(<?php echo $cat['tipo'] === 'principal' ? 'P' : 'S'; ?>)</span>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="tags" class="form-label text-slate-300"><?php echo htmlspecialchars(__('photo_tags', 'Tags')); ?></label>
                            <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="tags" name="tags" placeholder="viagem, ferias, verao">
                            <div class="form-text text-slate-500 small">Metadados descritivos simples, separados por vírgula.</div>
                        </div>

                        <div class="d-grid mt-4">
                            <button type="submit" class="btn btn-indigo py-2 fw-semibold"><i class="bi bi-cloud-arrow-up-fill me-2"></i>Efetuar Upload</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
