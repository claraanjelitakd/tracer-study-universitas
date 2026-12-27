// Menandai baris tabel admin yang sedang dipilih. Warnanya diatur oleh `.tabel-admin` di app.css.
const KONTROL = 'a, button, input, select, textarea, label';

export const pasangPilihanBaris = () => {
    document.addEventListener('click', (event) => {
        const baris = event.target.closest?.('.tabel-admin > tbody > tr');

        if (!baris || baris.querySelector(':scope > td[colspan]')) {
            return;
        }

        const sudahDipilih = baris.hasAttribute('data-dipilih');
        const lewatKontrol = Boolean(event.target.closest(KONTROL));

        // Klik tombol di dalam baris tidak membatalkan pilihan; klik ulang pada baris akan membatalkannya.
        if (sudahDipilih && lewatKontrol) {
            return;
        }

        baris.parentElement
            .querySelectorAll(':scope > tr[data-dipilih]')
            .forEach((lain) => lain.removeAttribute('data-dipilih'));

        if (!sudahDipilih) {
            baris.setAttribute('data-dipilih', '');
        }
    }, true);
};
