<?php
// index.php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = getDBConnection();
$translations = getTranslations();
$profile = getLoggedInProfile();
$userId = getLoggedInUserId();

// 1. Carrega todas as categorias para o filtro lateral/superior
$catsStmt = $pdo->query("SELECT * FROM categorias ORDER BY tipo ASC, nome ASC");
$allCategories = $catsStmt->fetchAll();

// 2. Constrói a consulta de fotos inicial
// Convidados: Vêem apenas fotos públicas.
// Utilizadores/Autenticados: Vêem fotos públicas + as suas próprias fotos privadas.
if (isLoggedIn()) {
    $photosStmt = $pdo->prepare("
        SELECT f.*, u.username, 
        (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
        FROM fotos f 
        JOIN utilizadores u ON f.dono_id = u.id 
        WHERE f.visibilidade = 'publico' OR f.dono_id = ? 
        ORDER BY f.data_upload DESC
    ");
    $photosStmt->execute([$userId]);
} else {
    $photosStmt = $pdo->prepare("
        SELECT f.*, u.username, 
        (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
        FROM fotos f 
        JOIN utilizadores u ON f.dono_id = u.id 
        WHERE f.visibilidade = 'publico' 
        ORDER BY f.data_upload DESC
    ");
    $photosStmt->execute();
}
$photos = $photosStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Banner Principal -->
<div class="row mb-5 text-center py-4 bg-slate-900 border border-slate-800 rounded-4 shadow-sm">
    <div class="col-12">
        <h1 class="display-5 fw-bold text-white mb-2">
            <span class="text-gradient"><?php echo htmlspecialchars(__('app_name', 'PixelShare')); ?></span>
        </h1>
        <p class="lead text-slate-400 max-w-2xl mx-auto"><?php echo htmlspecialchars(__('slogan', 'A sua galeria de fotografias online')); ?></p>
        <div class="d-flex justify-content-center gap-2 mt-3">
            <a href="api/rss.php" target="_blank" class="btn btn-outline-warning btn-sm border-warning">
                <i class="bi bi-rss-fill me-1"></i> RSS Feed
            </a>
            <?php if (!isLoggedIn()): ?>
                <a href="register.php" class="btn btn-indigo btn-sm">
                    <i class="bi bi-person-plus-fill me-1"></i> Começar Agora
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Barra de Pesquisa e Filtros AJAX -->
<div class="row mb-4 g-3 align-items-center">
    <div class="col-md-7">
        <div class="input-group">
            <span class="input-group-text bg-slate-950 border-slate-800 text-slate-400"><i class="bi bi-search"></i></span>
            <input type="text" id="liveSearch" class="form-control bg-slate-950 border-slate-800 text-white" 
                   placeholder="<?php echo htmlspecialchars(__('search_placeholder', 'Pesquise por título, tag ou categoria...')); ?>">
        </div>
    </div>
    <div class="col-md-5">
        <div class="d-flex gap-2">
            <select id="categoryFilter" class="form-select bg-slate-950 border-slate-800 text-white">
                <option value=""><?php echo htmlspecialchars(__('filter_all', 'Todas as Categorias')); ?></option>
                <?php foreach ($allCategories as $cat): ?>
                    <option value="<?php echo (int)$cat['id']; ?>">
                        <?php echo htmlspecialchars($cat['nome']); ?> 
                        (<?php echo htmlspecialchars($cat['tipo'] === 'principal' ? __('nav_admin_categories', 'Principal') : __('nav_sec_categories', 'Secundária')); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="clearFilter" class="btn btn-outline-slate text-white border-slate-800"><i class="bi bi-x-lg"></i></button>
        </div>
    </div>
</div>

<!-- Grid de Fotografias -->
<div class="row g-4" id="galleryContainer">
    <?php if (empty($photos)): ?>
        <div class="col-12 text-center py-5">
            <div class="display-3 text-slate-600 mb-3"><i class="bi bi-camera"></i></div>
            <p class="text-slate-400 fs-5"><?php echo htmlspecialchars(__('no_photos', 'Nenhuma fotografia pública encontrada.')); ?></p>
        </div>
    <?php else: ?>
        <?php foreach ($photos as $photo): ?>
            <?php 
            $photoId = (int)$photo['id'];
            $file = htmlspecialchars($photo['ficheiro']);
            $title = htmlspecialchars($photo['titulo']);
            $desc = htmlspecialchars($photo['descricao'] ?? '');
            $author = htmlspecialchars($photo['username']);
            $uploadDate = date('d-m-Y', strtotime($photo['data_upload']));
            $isPrivate = $photo['visibilidade'] === 'privado';
            $tags = htmlspecialchars($photo['tags_list'] ?? '');
            ?>
            <div class="col-sm-6 col-md-4 col-lg-3 gallery-item">
                <div class="card card-custom h-100 border-slate-800 bg-slate-900 rounded-3 overflow-hidden shadow-sm hover-up">
                    <div class="position-relative overflow-hidden group ratio ratio-4x3">
                        <?php if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['mp4', 'webm'])): ?>
                            <video src="uploads/fotos/<?php echo $file; ?>" muted class="img-fluid object-fit-cover transition-transform duration-300 w-100" style="height: 250px;"></video>
                        <?php else: ?>
                            <img src="uploads/fotos/<?php echo $file; ?>" alt="<?php echo $title; ?>" class="img-fluid object-fit-cover transition-transform duration-300">
                        <?php endif; ?>
                        
                        <!-- Badges de Visibilidade e Geotag -->
                        <div class="position-absolute top-0 start-0 m-2 d-flex flex-column gap-1">
                            <?php if ($isPrivate): ?>
                                <span class="badge bg-danger text-white d-flex align-items-center gap-1 shadow-sm">
                                    <i class="bi bi-lock-fill"></i> <?php echo htmlspecialchars(__('photo_private', 'Privada')); ?>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($photo['latitude']) && !empty($photo['longitude'])): ?>
                                <span class="badge bg-indigo text-white d-flex align-items-center gap-1 shadow-sm" title="Geotagged">
                                    <i class="bi bi-geo-alt-fill"></i> GPS
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="card-body d-flex flex-column justify-content-between p-3">
                        <div>
                            <h6 class="card-title fw-bold text-white mb-1 text-truncate"><?php echo $title; ?></h6>
                            <p class="card-text text-slate-400 small text-truncate mb-2"><?php echo $desc; ?></p>
                        </div>
                        
                        <div class="border-top border-slate-800 pt-2 mt-2 d-flex align-items-center justify-content-between">
                            <span class="small text-slate-500 text-truncate">
                                <?php echo htmlspecialchars(__('photo_by', 'Por')); ?> <strong><?php echo $author; ?></strong>
                            </span>
                            <span class="small text-slate-600 fs-7"><?php echo $uploadDate; ?></span>
                        </div>
                    </div>
                    
                    <!-- Link de Detalhe -->
                    <a href="pages/foto.php?id=<?php echo $photoId; ?>" class="stretched-link"></a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Scripts de Pesquisa e AJAX -->
<script src="assets/js/pesquisa.js"></script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
