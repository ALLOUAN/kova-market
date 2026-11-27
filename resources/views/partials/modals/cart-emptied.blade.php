{{-- The last article taken out of the cart (CartController::afterRemoval): the visitor lands on the home page and this
     window says so, once (a flashed session value: a reload does not bring it back). Closed with its buttons, Échap or
     a click beside it. --}}
<x-modal id="kovaCartEmptiedModal" dialog-class="modal-dialog-centered xxs-size" labelled>
    <div class="rbt-top-folder-shape-wrapper">
        <div class="kova-cart-emptied">
            <span class="kova-cart-emptied__icon" aria-hidden="true">
                <i class="fa-solid fa-cart-shopping"></i>
                <span class="kova-cart-emptied__zero">0</span>
            </span>
            <h2 class="kova-cart-emptied__title h4" id="kovaCartEmptiedModalLabel">Votre panier est vide !</h2>
            <p class="kova-cart-emptied__text">Vous avez supprimé tous les articles de votre panier. Découvrez nos produits et trouvez votre prochain coup de cœur.</p>
            <a class="rbt-btn w-100 kova-cart-emptied__cta" href="{{ route('shop.index') }}"><i class="fa-solid fa-bag-shopping me-2" aria-hidden="true"></i>Continuer mes achats</a>
            <button type="button" class="kova-cart-emptied__close" data-bs-dismiss="modal">Fermer</button>
        </div>
    </div>
</x-modal>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.getElementById('kovaCartEmptiedModal');
        if (!modal || !window.bootstrap) return;
        // Never two windows at once: the newsletter invitation waits for another page.
        const invitation = document.getElementById('newsletterModal');
        if (invitation) invitation.dataset.suppressed = '1';
        const window_ = bootstrap.Modal.getOrCreateInstance(modal);
        let opened = false;
        modal.addEventListener('shown.bs.modal', () => { opened = true; }, { once: true });
        window_.show();
        // Échap closes it even while it is still opening (Bootstrap ignores it until the opening is over).
        const onEscape = (event) => {
            if (event.key !== 'Escape') return;
            document.removeEventListener('keydown', onEscape);
            opened ? window_.hide() : modal.addEventListener('shown.bs.modal', () => window_.hide(), { once: true });
        };
        document.addEventListener('keydown', onEscape);
        modal.addEventListener('hidden.bs.modal', () => document.removeEventListener('keydown', onEscape), { once: true });
    });
</script>
