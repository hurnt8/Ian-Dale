{{-- Réglage « après l'envoi » des constructeurs de formulaire : message de remerciement ou redirection.
     Variable : $f (config du formulaire) --}}
@php
    $after = old('form.after_submit', $f['after_submit'] ?? 'message');
@endphp
<div class="col-12">
    <div class="border rounded-3 p-3 bg-white" id="after-submit">
        <div class="fw-semibold mb-2"><i class="bi bi-check2-circle me-1"></i>Après l'envoi du formulaire</div>
        <div class="d-flex flex-wrap gap-3 mb-2">
            <div class="form-check">
                <input type="radio" name="form[after_submit]" value="message" class="form-check-input" id="after_message" @checked($after !== 'redirect')>
                <label class="form-check-label" for="after_message">Afficher un message</label>
            </div>
            <div class="form-check">
                <input type="radio" name="form[after_submit]" value="redirect" class="form-check-input" id="after_redirect" @checked($after === 'redirect')>
                <label class="form-check-label" for="after_redirect">Rediriger vers une page</label>
            </div>
        </div>
        <div data-after="message">
            <label class="form-label small mb-1" for="form_thanks">Message affiché après l'envoi</label>
            <input name="form[thanks]" id="form_thanks" value="{{ $f['thanks'] }}" maxlength="500" class="form-control" placeholder="Ex. : Merci, votre réponse a bien été enregistrée.">
        </div>
        <div data-after="redirect">
            <label class="form-label small mb-1" for="form_redirect_url">Adresse de redirection</label>
            <input type="url" name="form[redirect_url]" id="form_redirect_url" value="{{ $f['redirect_url'] ?? '' }}" maxlength="500" class="form-control" placeholder="https://www.votre-site.fr/merci">
            <div class="form-text">Le client est envoyé sur cette page dès qu'il a répondu. Adresse invalide = le message est affiché à la place.</div>
        </div>
    </div>
</div>
<script>
(() => {
    const box = document.getElementById('after-submit');
    const sync = () => {
        const mode = box.querySelector('[name="form[after_submit]"]:checked')?.value ?? 'message';
        box.querySelectorAll('[data-after]').forEach(el => el.classList.toggle('d-none', el.dataset.after !== mode));
    };
    box.addEventListener('change', sync);
    sync();
})();
</script>
