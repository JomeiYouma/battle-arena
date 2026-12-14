/**
 * SHARED TOOLTIP SYSTEM
 * Shows skill and blessing descriptions
 */

function initializeTooltipSystem() {
    const tooltip = document.getElementById('customTooltip');
    if (!tooltip) return;
    
    document.addEventListener('mouseover', function(e) {
        const target = e.target.closest('[data-tooltip]');
        if (target) {
            const text = target.getAttribute('data-tooltip');
            tooltip.textContent = text;
            tooltip.classList.add('visible');
            positionTooltip(e);
        }
    });
    
    document.addEventListener('mouseout', function(e) {
        const target = e.target.closest('[data-tooltip]');
        if (target) {
            tooltip.classList.remove('visible');
        }
    });
    
    document.addEventListener('mousemove', function(e) {
        if (tooltip.classList.contains('visible')) {
            positionTooltip(e);
        }
    });
    
    function positionTooltip(e) {
        const padding = 8;
        const offsetX = 8; // Offset to the right of the cursor
        const offsetY = 8; // Offset below the cursor
        
        let x = e.clientX + offsetX;
        let y = e.clientY + offsetY;
        
        // Not enough room on the right: flip to the left
        if (x + tooltip.offsetWidth > window.innerWidth - padding) {
            x = e.clientX - tooltip.offsetWidth - offsetX;
        }
        
        // Keep it inside the bottom edge
        if (y + tooltip.offsetHeight > window.innerHeight - padding) {
            y = e.clientY - tooltip.offsetHeight - offsetY;
        }
        
        tooltip.style.left = x + 'px';
        tooltip.style.top = y + 'px';
    }
}

// Auto-initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeTooltipSystem);
} else {
    initializeTooltipSystem();
}
