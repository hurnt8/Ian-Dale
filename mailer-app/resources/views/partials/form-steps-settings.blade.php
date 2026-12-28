{{-- Réglage « formulaire en deux étapes » des constructeurs de formulaire (messages et vues).
     Variable : $f (config du formulaire). Chaque champ choisit son étape (select data-n="step").
     Inclure aussi partials.form-steps-script dans le script du constructeur. --}}
<div class="col-12">
    <div class="border rounded-3 p-3 bg-white">
        <div class="form-check form-switch mb-0">
            <input type="hidden" name="form[two_steps]" value="0">
            <input type="checkbox" name="form[two_steps]" value="1" class="form-check-input" id="form_two_steps" @checked($f['two_steps'] ?? false)>
            <label class="form-check-label fw-semibold" for="form_two_steps">Formulaire en deux étapes</label>
        </div>
        <div class="form-text mt-1">
            Le client remplit d'abord les champs de l'étape 1, clique sur le bouton ci-dessous, puis remplit l'étape 2 et envoie.
            Choisissez l'étape de chaque champ dans la liste des champs (au moins un champ par étape).
        </div>
        <div class="mt-2" data-two-steps-only>
            <label class="form-label small mb-1" for="form_next_label">Texte du bouton pour passer à l'étape 2</label>
            <input name="form[next_label]" id="form_next_label" value="{{ $f['next_label'] ?? 'Continuer' }}" maxlength="60" class="form-control" placeholder="Ex. : Continuer, Suivant, Étape suivante">
        </div>
    </div>
</div>
