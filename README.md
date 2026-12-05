# PDF Editor Online

WordPress plugin that embeds a browser-based PDF editor with shortcode:

\`\`\`
[pdf_editor_online]
\`\`\`

## Features
- PDF preview with page navigation and zoom
- Add text and images
- Cover selected page areas
- Rotate and delete pages
- Merge another PDF into the current document
- Export the edited PDF in the browser

## Install
Upload the plugin ZIP in WordPress → Plugins → Add New → Upload Plugin, activate it, then add the shortcode to a page.

The editor uses PDF.js and pdf-lib from public CDNs. PDF files are processed in the visitor's browser; this initial version does not upload document contents to the WordPress server.

## Notes
This initial browser edition adds text and cover overlays; it does not yet rewrite existing embedded PDF text spans or provide OCR for scanned documents. The Windows edition is intended for advanced native-text editing and OCR.
