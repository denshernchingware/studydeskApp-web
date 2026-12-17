# StudyDesk Library

Open **Study Tools → Library → Upload resources**. Add PDFs and DOCX files in repeatable batches of eight, up to 10 MB per document. Choose an optional subject to make the documents easier to find in Quizzes.

StudyDesk keeps originals and extracted text private. Owners can download originals, preview the text, change a resource’s subject or delete it. This does not use AI: PDFs are parsed by smalot/pdfparser and DOCX is read from the document’s Word XML. Image-only scans need a text layer before StudyDesk can use them; the Library keeps the original and labels it as having no readable text.

In **Study Tools → Quizzes**, select up to five ready Library documents when you want the quiz to use them. No document text is sent to the AI service on upload or preview. Choosing documents and generating a quiz sends bounded excerpts of those selected documents to the configured quiz provider.

For deployment, install the locked Composer dependencies, make sure PHP's zip and DOM/XML extensions are enabled, and run migrations. Keep the local storage disk private. Set PHP upload_max_filesize to at least 10M and post_max_size to at least 16M; any proxy upload limit must also allow the upload.
