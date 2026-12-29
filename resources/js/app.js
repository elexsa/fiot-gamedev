import './bootstrap';
import './admission-calculator';


import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse'

import { initWinterTheme } from './winter-theme';

Alpine.plugin(collapse)
window.Alpine = Alpine;


import L from 'leaflet';
// Make Leaflet globally available (optional, for use directly within Blade)
window.L = L;


// Global game store for the easter egg logic
Alpine.store('game', {
    hp: 2, // Starting HP (2 halves = 1 full heart)
    
    // Method to handle boss damage
    takeDamage() {
        if (this.hp > 0) {
            this.hp--;
            if (this.hp === 0) {
                setTimeout(() => alert("GAME OVER! Footer Boss Defeated."), 400);
            }
        }
    }
});

initWinterTheme(Alpine);

// Initialize Alpine
Alpine.start();

// CSS is applied — reveal the page (anti-FOUC, see layout head)
document.documentElement.classList.add('ready');