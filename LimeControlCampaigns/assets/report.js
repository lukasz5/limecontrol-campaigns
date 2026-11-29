// SPDX-License-Identifier: GPL-2.0-or-later
const printButton = document.getElementById('lc-report-print');
if (printButton) {
    printButton.hidden = false;
    printButton.addEventListener('click', () => window.print());
}

function openReportSettings(hash) {
    if (hash === '#metric-settings' || hash === '#register-settings') {
        document.getElementById(hash.slice(1)).open = true;
    }
}

for (const link of document.querySelectorAll('a[href="#metric-settings"], a[href="#register-settings"]')) {
    link.addEventListener('click', () => openReportSettings(link.hash));
}
window.addEventListener('hashchange', () => openReportSettings(window.location.hash));
openReportSettings(window.location.hash);
