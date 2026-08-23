/**
 * Modules/Campaign/resources/assets/js/campaign.js
 * Entry point JS module Campaign.
 * Build: vite.config.backend.js → public/build/backend/assets/modules/campaign.[hash].js
 *
 * Blade:
 *   @push('scripts')
 *       @vite(['Modules/Campaign/resources/assets/js/campaign.js'], 'build/backend')
 *   @endpush
 *
 * Globals từ core bundle (không cần import):
 *   window.Alpine, window.$, window.TomSelect, window.Tabulator (khi tabulator.js đã load)
 */

import './pages/campaign-index.js';
