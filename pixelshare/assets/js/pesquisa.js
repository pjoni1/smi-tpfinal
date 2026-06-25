// assets/js/pesquisa.js

document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("liveSearch");
    const categorySelect = document.getElementById("categoryFilter");
    const clearButton = document.getElementById("clearFilter");
    const galleryContainer = document.getElementById("galleryContainer");

    if (!galleryContainer) return;

    // Obtém a URL base do projeto dinamicamente
    const scriptTag = document.querySelector('script[src*="pesquisa.js"]');
    let baseUrl = "/";
    if (scriptTag) {
        const src = scriptTag.getAttribute("src");
        baseUrl = src.substring(0, src.indexOf("assets/js/pesquisa.js"));
    }

    let debounceTimeout = null;

    // Listener para o input de texto (com Debounce para otimização)
    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(debounceTimeout);
            debounceTimeout = setTimeout(performSearch, 250);
        });
    }

    // Listener para a mudança de categoria
    if (categorySelect) {
        categorySelect.addEventListener("change", performSearch);
    }

    // Botão de limpar filtros
    if (clearButton) {
        clearButton.addEventListener("click", function () {
            if (searchInput) searchInput.value = "";
            if (categorySelect) categorySelect.value = "";
            performSearch();
        });
    }

    function performSearch() {
        const query = searchInput ? encodeURIComponent(searchInput.value) : "";
        const catId = categorySelect ? encodeURIComponent(categorySelect.value) : "";

        // Mostra estado de carregamento suave
        galleryContainer.style.opacity = "0.5";

        fetch(baseUrl + `api/pesquisa.php?q=${query}&cat_id=${catId}`)
            .then(response => response.json())
            .then(data => {
                galleryContainer.style.opacity = "1";
                if (data && data.success) {
                    renderPhotos(data.photos);
                } else {
                    renderNoPhotos("Ocorreu um erro no processamento do pedido.");
                }
            })
            .catch(err => {
                galleryContainer.style.opacity = "1";
                console.error("Erro AJAX na pesquisa:", err);
                renderNoPhotos("Erro ao ligar ao servidor.");
            });
    }

    function renderPhotos(photos) {
        galleryContainer.innerHTML = "";

        if (photos.length === 0) {
            renderNoPhotos("Nenhuma fotografia pública encontrada.");
            return;
        }

        photos.forEach(photo => {
            const cardCol = document.createElement("div");
            cardCol.classList.add("col-sm-6", "col-md-4", "col-lg-3", "gallery-item");

            const isPrivateBadge = photo.visibilidade === "privado" 
                ? `<span class="badge bg-danger text-white d-flex align-items-center gap-1 shadow-sm"><i class="bi bi-lock-fill"></i> Privada</span>`
                : "";

            const isGpsBadge = (photo.latitude !== null && photo.longitude !== null)
                ? `<span class="badge bg-indigo text-white d-flex align-items-center gap-1 shadow-sm" title="Geotagged"><i class="bi bi-geo-alt-fill"></i> GPS</span>`
                : "";

            const isVideo = photo.ficheiro.toLowerCase().endsWith('.mp4') || photo.ficheiro.toLowerCase().endsWith('.webm');
            const mediaTag = isVideo 
                ? `<video src="${baseUrl}uploads/fotos/${photo.ficheiro}" muted class="img-fluid object-fit-cover transition-transform duration-300 w-100" style="height: 250px;"></video>`
                : `<img src="${baseUrl}uploads/fotos/${photo.ficheiro}" alt="${photo.titulo}" class="img-fluid object-fit-cover transition-transform duration-300">`;

            cardCol.innerHTML = `
                <div class="card card-custom h-100 border-slate-800 bg-slate-900 rounded-3 overflow-hidden shadow-sm hover-up">
                    <div class="position-relative overflow-hidden ratio ratio-4x3">
                        ${mediaTag}
                        <div class="position-absolute top-0 start-0 m-2 d-flex flex-column gap-1">
                            ${isPrivateBadge}
                            ${isGpsBadge}
                        </div>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-between p-3">
                        <div>
                            <h6 class="card-title fw-bold text-white mb-1 text-truncate">${photo.titulo}</h6>
                            <p class="card-text text-slate-400 small text-truncate mb-2">${photo.descricao}</p>
                        </div>
                        <div class="border-top border-slate-800 pt-2 mt-2 d-flex align-items-center justify-content-between">
                            <span class="small text-slate-500 text-truncate">
                                Por <strong>${photo.username}</strong>
                            </span>
                            <span class="small text-slate-600 fs-7">${photo.data_upload}</span>
                        </div>
                    </div>
                    <a href="${baseUrl}pages/foto.php?id=${photo.id}" class="stretched-link"></a>
                </div>
            `;
            galleryContainer.appendChild(cardCol);
        });
    }

    function renderNoPhotos(message) {
        galleryContainer.innerHTML = `
            <div class="col-12 text-center py-5">
                <div class="display-3 text-slate-600 mb-3"><i class="bi bi-camera"></i></div>
                <p class="text-slate-400 fs-5">${message}</p>
            </div>
        `;
    }
});
