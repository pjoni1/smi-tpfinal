// assets/js/validation.js

document.addEventListener("DOMContentLoaded", function () {
    let rules = {};

    // Obtém a URL base do projeto dinamicamente
    const scriptTag = document.querySelector('script[src*="validation.js"]');
    let baseUrl = "/";
    if (scriptTag) {
        const src = scriptTag.getAttribute("src");
        baseUrl = src.substring(0, src.indexOf("assets/js/validation.js"));
    }

    // Carrega as regras de validação da API
    fetch(baseUrl + "api/validation_rules.php")
        .then(response => response.json())
        .then(data => {
            rules = data;
            initializeForms();
        })
        .catch(err => console.error("Erro ao carregar regras de validação:", err));

    function initializeForms() {
        const forms = document.querySelectorAll("form.needs-validation");

        forms.forEach(form => {
            form.addEventListener("submit", function (event) {
                let isValid = true;

                // Valida cada campo que tem regras correspondentes
                for (const fieldName in rules) {
                    const input = form.querySelector(`[name="${fieldName}"]`);
                    if (input) {
                        const errors = validateField(fieldName, input.value);
                        if (errors.length > 0) {
                            isValid = false;
                            showFieldError(input, errors[0]);
                        } else {
                            clearFieldError(input);
                        }
                    }
                }

                // Se o formulário tiver validação padrão de upload, garante campos obrigatórios gerais
                const fileInputs = form.querySelectorAll('input[type="file"]');
                fileInputs.forEach(fileInput => {
                    if (fileInput.hasAttribute("required") && fileInput.files.length === 0) {
                        isValid = false;
                        showFieldError(fileInput, "Por favor, selecione um ficheiro para carregar.");
                    } else {
                        clearFieldError(fileInput);
                    }
                });

                if (!isValid) {
                    event.preventDefault();
                    event.stopPropagation();
                }

                form.classList.add("was-validated");
            }, false);

            // Validação em tempo real ao mudar/escrever no campo
            for (const fieldName in rules) {
                const input = form.querySelector(`[name="${fieldName}"]`);
                if (input) {
                    input.addEventListener("input", function () {
                        const errors = validateField(fieldName, input.value);
                        if (errors.length > 0) {
                            showFieldError(input, errors[0]);
                        } else {
                            clearFieldError(input);
                        }
                    });
                }
            }
        });
    }

    function validateField(fieldName, value) {
        const fieldRules = rules[fieldName];
        const errors = [];
        if (!fieldRules) return errors;

        const val = value.trim();

        // Required Check
        if (fieldRules.required && val === "") {
            errors.push("Este campo é obrigatório.");
            return errors;
        }

        if (val === "") return errors;

        // Min Length Check
        if (fieldRules.minLength && val.length < fieldRules.minLength) {
            errors.push(`Deve ter pelo menos ${fieldRules.minLength} caracteres.`);
        }

        // Max Length Check
        if (fieldRules.maxLength && val.length > fieldRules.maxLength) {
            errors.push(`Não pode exceder ${fieldRules.maxLength} caracteres.`);
        }

        // Regex Pattern Check
        if (fieldRules.pattern) {
            const regex = new RegExp(fieldRules.pattern);
            if (!regex.test(val)) {
                errors.push("Formato inválido. Caracteres especiais não permitidos.");
            }
        }

        // Format Check (Email)
        if (fieldRules.format && fieldRules.format === "email") {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(val)) {
                errors.push("Endereço de e-mail inválido.");
            }
        }

        return errors;
    }

    function showFieldError(input, message) {
        input.classList.remove("is-valid");
        input.classList.add("is-invalid");

        // Encontra ou cria o elemento de feedback de erro
        let feedback = input.nextElementSibling;
        if (!feedback || !feedback.classList.contains("invalid-feedback")) {
            feedback = document.createElement("div");
            feedback.classList.add("invalid-feedback");
            input.parentNode.insertBefore(feedback, input.nextSibling);
        }
        feedback.textContent = message;
    }

    function clearFieldError(input) {
        input.classList.remove("is-invalid");
        input.classList.add("is-valid");
        const feedback = input.nextElementSibling;
        if (feedback && feedback.classList.contains("invalid-feedback")) {
            feedback.textContent = "";
        }
    }
});
