{{-- JS des constructeurs : affiche les réglages d'étape seulement quand « deux étapes » est coché.
     À inclure dans le <script> du constructeur, après la création des lignes de champs. Variable JS attendue : list --}}
{
    const twoSteps = document.getElementById('form_two_steps');
    const syncSteps = () => document.querySelectorAll('[data-two-steps-only]')
        .forEach(el => el.classList.toggle('d-none', !twoSteps.checked));
    twoSteps.addEventListener('change', syncSteps);
    new MutationObserver(syncSteps).observe(list, { childList: true }); // nouveaux champs ajoutés
    syncSteps();
}
