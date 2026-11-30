<?php
return ['up'=>[
    'ALTER TABLE documents ADD COLUMN service_id INTEGER REFERENCES catalog(id)',
    "UPDATE documents SET service_id=(SELECT id FROM catalog WHERE kind='service' AND name=documents.title ORDER BY id LIMIT 1) WHERE title<>''",
    'CREATE INDEX idx_documents_service ON documents(service_id)',
], 'down'=>[]];
