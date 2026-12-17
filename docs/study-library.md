# StudyDesk Library

Open **Study Tools → Library → Upload resources**. Add PDFs and DOCX files in repeatable batches of eight, up to 10 MB per document. Choose an optional subject to make the documents easier to find in Quizzes. Search the Library by document name.

PDF cards show the first page and page count. The browser uses a locally hosted PDF.js worker only for cards that come into view. Click the card's cover or name, or choose **Open PDF**, to read the original on a dedicated StudyDesk page. Use **Previous** and **Next** to turn pages, the zoom controls to make text larger, and **Download PDF** to save the original. An image-only scan can show a cover even though it cannot be used in quizzes without a text layer. If a cover cannot be rendered, the card still opens the reader and offers the original as a download.

StudyDesk keeps originals and extracted text private. The card preview, custom reader and download routes all check the signed-in account owns the file. A copied preview link does not grant access to another account. Owners can change a resource's subject or delete it. Extraction is local and uses no AI: PDFs are parsed by smalot/pdfparser and DOCX is read from the document's Word XML.

In **Study Tools → Quizzes**, select up to five ready Library documents when you want the quiz to use them. No document text is sent to the AI service on upload or preview. Choosing documents and generating a quiz sends bounded excerpts of those selected documents to the configured quiz provider.

For deployment, install the locked Composer dependencies, make sure PHP's zip and DOM/XML extensions are enabled, and run migrations. Keep the local storage disk private. Set PHP upload_max_filesize to at least 10M and post_max_size to at least 16M; any proxy upload limit must also allow the upload.

Build the browser assets with `npm ci` followed by `npm run build`. Deploy the resulting `public/build` manifest and assets together, including the `.mjs` worker, which must be served with a JavaScript MIME type. No CDN is needed for the PDF previews.
