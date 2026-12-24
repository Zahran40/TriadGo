// Cart Navbar Integration - Database Version
(function() {
    'use strict';
    
    // Update cart count in navbar
    function updateNavCartCount() {
        // Only work with authenticated users
        const userIdMeta = document.querySelector('meta[name="user-id"]');
        if (!userIdMeta) {
            // Not authenticated, hide cart count
            document.querySelectorAll('.cart-count').forEach((el) => el.classList.add('hidden'));
            return;
        }
        
        // Get cart count from database
        fetch('/cart/count', {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.querySelectorAll('.cart-count').forEach((el) => {
                    el.textContent = data.count > 99 ? '99+' : data.count;
                    el.classList.toggle('hidden', !(data.count > 0));
                });
            }
        })
        .catch(error => {
            console.log('Cart count update failed (user may not be authenticated):', error.message);
        });
    }
    
    // Update cart count on page load
    document.addEventListener('DOMContentLoaded', updateNavCartCount);
    
    // Listen for custom cart update events
    window.addEventListener('cartUpdated', updateNavCartCount);
    
    // Expose function globally for other scripts to use
    window.updateNavCartCount = updateNavCartCount;
})();
