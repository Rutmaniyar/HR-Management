ALTER TABLE company_documents
    ADD COLUMN replaces_id INT UNSIGNED NULL,
    ADD COLUMN content_sha256 CHAR(64) NULL,
    ADD UNIQUE KEY uq_document_replacement (replaces_id),
    ADD CONSTRAINT fk_company_document_predecessor FOREIGN KEY (replaces_id) REFERENCES company_documents(id) ON DELETE SET NULL;
