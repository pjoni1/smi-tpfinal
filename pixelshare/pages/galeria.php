<?php
// pages/galeria.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

// Carrega todas as categorias
$catsStmt = $pdo->query("SELECT * FROM categorias ORDER BY tipo ASC, nome ASC");
$allCategories = $catsStmt->fetchAll();

// Trata filtro de categoria enviado via URL
$filterCat = isset($_GET['cat']) ? (int)$_GET['cat'] : null;

if ($filterCat) {
    if (isLoggedIn()) {
        $stmt = $pdo->prepare("
            SELECT f.*, u.username,
            (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
            FROM fotos f 
            JOIN utilizadores u ON f.dono_id = u.id 
            JOIN foto_categorias fc ON f.id = fc.foto_id
            WHERE (f.visibilidade = 'publico' OR f.dono_id = ?) AND fc.categoria_id = ?
            ORDER BY f.data_upload DESC
        ");
        $stmt->execute([$userId, $filterCat]);
    } else {
        $stmt = $pdo->prepare("
            SELECT f.*, u.username,
            (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
            FROM fotos f 
            JOIN utilizadores u ON f.dono_id = u.id 
            JOIN foto_categorias fc ON f.id = fc.foto_id
            WHERE f.visibilidade = 'publico' AND fc.categoria_id = ?
            ORDER BY f.data_upload DESC
        ");
        $stmt->execute([$filterCat]);
    }
} else {
    if (isLoggedIn()) {
        $stmt = $pdo->prepare("
            SELECT f.*, u.username,
            (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
            FROM fotos f 
            JOIN utilizadores u ON f.dono_id = u.id 
            WHERE f.visibilidade = 'publico' OR f.dono_id = ? 
            ORDER BY f.data_upload DESC
        ");
        $stmt->execute([$userId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT f.*, u.username,
            (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
            FROM fotos f 
            JOIN utilizadores u ON f.dono_id = u.id 
            WHERE f.visibilidade = 'publico' 
            ORDER BY f.data_upload DESC
        ");
        $stmt->execute();
    }
}
$photos = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-images text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('nav_home', 'Galeria de Fotografias')); ?></h3>
        <p class="text-slate-400 small">Explore e filtre as melhores imagens da nossa comunidade.</p>
    </div>
</div>

<div class="row">
    <!-- Barra Lateral de Categorias -->
    <div class="col-lg-3 mb-4">
        <div class="card card-custom border-slate-800 bg-slate-900 rounded-3 p-3">
            <h5 class="fw-bold text-white mb-3"><i class="bi bi-filter-left me-1"></i>Filtro</h5>
            <div class="list-group list-group-flush">
                <a href="galeria.php" class="list-group-item list-group-item-action bg-transparent border-0 text-slate-300 ps-0 <?php echo !$filterCat ? 'fw-bold text-indigo-400' : ''; ?>">
                    <i class="bi bi-collection me-2"></i><?php echo htmlspecialchars(__('filter_all', 'Todas as Categorias')); ?>
                </a>
                
                <?php foreach ($allCategories as $cat): ?>
                    <a href="galeria.php?cat=<?php echo (int)$cat['id']; ?>" 
                       class="list-group-item list-group-item-action bg-transparent border-0 text-slate-300 ps-0 <?php echo $filterCat === (int)$cat['id'] ? 'fw-bold text-indigo-400' : ''; ?>">
                        <i class="bi bi-hash me-1 text-slate-500"></i><?php echo htmlspecialchars($cat['nome']); ?>
                        <span class="badge bg-slate-800 float-end text-slate-500 fs-8">
                            <?php echo $cat['tipo'] === 'principal' ? 'P' : 'S'; ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Grid de Imagens -->
    <div class="col-lg-9">
        <div class="row g-4" id="galleryContainer">
            <?php if (empty($photos)): ?>
                <div class="col-12 text-center py-5">
                    <div class="display-3 text-slate-600 mb-3"><i class="bi bi-camera"></i></div>
                    <p class="text-slate-400 fs-5"><?php echo htmlspecialchars(__('no_photos', 'Nenhuma fotografia encontrada nesta categoria.')); ?></p>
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
                    ?>
                    <div class="col-sm-6 col-md-4 gallery-item">
                        <div class="card card-custom h-100 border-slate-800 bg-slate-900 rounded-3 overflow-hidden shadow-sm hover-up">
                            <div class="ratio ratio-4x3 position-relative overflow-hidden">
                            <?php if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['mp4', 'webm'])): ?>
                                <video src="../uploads/fotos/<?php echo $file; ?>" controls class="img-fluid object-fit-cover w-100" style="height: 250px;"></video>
                            <?php else: ?>
                                <img src="../uploads/fotos/<?php echo $file; ?>" alt="<?php echo $title; ?>" class="img-fluid object-fit-cover">
                            <?php endif; ?>
                                
                                <div class="position-absolute top-0 start-0 m-2 d-flex flex-column gap-1">
                                    <?php if ($isPrivate): ?>
                                        <span class="badge bg-danger text-white d-flex align-items-center gap-1 shadow-sm">
                                            <i class="bi bi-lock-fill"></i> <?php echo htmlspecialchars(__('photo_private', 'Privada')); ?>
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
                            
                            <a href="foto.php?id=<?php echo $photoId; ?>" class="stretched-link"></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
