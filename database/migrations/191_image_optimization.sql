-- Image optimization (compression with ImageMagick) for uploaded images.
-- Settings › Bildoptimierung: optimize new uploads automatically and choose
-- the compression level; existing images can be optimized there as well.
-- AI-generated images (article ad images and their copies in the article
-- gallery) are never optimized, so gallery copies are flagged.

CREATE TABLE image_optimization_settings (
    id                  TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    optimize_on_upload  TINYINT(1)       NOT NULL DEFAULT 0,
    compression_level   VARCHAR(20)      NOT NULL DEFAULT 'medium', -- low | medium | high, see App\Domain\Image\ImageCompressionLevel
    CONSTRAINT chk_image_optimization_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO image_optimization_settings (id) VALUES (1);

-- Files that have already been optimized (path relative to storage/uploads/),
-- so bulk runs skip them instead of compressing them again and again.
CREATE TABLE optimized_images (
    file_path         VARCHAR(500)  NOT NULL PRIMARY KEY,
    compression_level VARCHAR(20)   NOT NULL,
    original_bytes    INT UNSIGNED  NOT NULL,
    optimized_bytes   INT UNSIGNED  NOT NULL,
    optimized_at      DATETIME      NOT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

ALTER TABLE article_images
    ADD COLUMN is_ai_generated TINYINT(1) NOT NULL DEFAULT 0 AFTER position; -- copy of an AI ad image, never optimized
