const fs = require('node:fs');
for (const file of ['sweetalert2.min.js', 'sweetalert2.min.css']) {
  fs.copyFileSync(`node_modules/sweetalert2/dist/${file}`, `public/assets/${file}`);
}

for (const file of ['html2pdf.bundle.min.js','html2pdf.bundle.min.js.LICENSE.txt']) {
  fs.copyFileSync('node_modules/html2pdf.js/dist/' + file, 'public/assets/' + file);
}
