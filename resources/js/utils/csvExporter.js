// Menghasilkan dan mengunduh berkas CSV dengan BOM UTF-8 (\uFEFF) agar kolom/karakter Indonesia terbaca rapi di Microsoft Excel.
export const exportToCsv = (columns, rows, filename) => {
    if (!columns?.length || !rows?.length) return; // Abaikan jika tidak ada kolom atau baris data.
    // Susun baris header CSV (escape tanda kutip ganda `"` menjadi `""`).
    const headerRow = columns.map((col) => `"${String(col.label || col.key || '').replace(/"/g, '""')}"`).join(',');
    // Susun setiap baris data sesuai urutan kunci kolom.
    const dataRows = rows.map((row) => {
        return columns.map((col) => {
            let val = row[col.key];
            if (val === null || val === undefined) val = ''; // Kosongkan jika null/undefined.
            if (typeof val === 'object') val = JSON.stringify(val); // Serialisasi jika berbentuk objek/array.
            return `"${String(val).replace(/"/g, '""')}"`;
        }).join(',');
    });
    const csvContent = '\uFEFF' + [headerRow, ...dataRows].join('\r\n'); // Tambahkan BOM UTF-8 di awal file.
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob); // Buat URL sementara di memori browser.
    const link = document.createElement('a');
    link.href = url;
    link.setAttribute('download', filename.endsWith('.csv') ? filename : `${filename}.csv`);
    document.body.appendChild(link);
    link.click(); // Picu unduhan file CSV secara otomatis.
    document.body.removeChild(link);
    URL.revokeObjectURL(url); // Bebaskan memori URL sementara.
};
