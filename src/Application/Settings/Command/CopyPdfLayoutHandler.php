<?php

declare(strict_types=1);

namespace App\Application\Settings\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfLayoutBlueprint;
use App\Domain\Settings\PdfLayout\PdfLayoutSettingsRepositoryInterface;

/**
 * Copies the design of the source document type to the targets:
 *
 * - every block both types have (first and continuation pages) takes over
 *   the source's position, size, font size and visibility, or goes back to
 *   automatic if it is automatic in the source;
 *   blocks only the target has stay as they are;
 * - the presentation of the info block (lines/table, number after the
 *   title) is taken over, its content (lines, heading) stays per document
 *   type because the placeholders and labels differ.
 */
final class CopyPdfLayoutHandler implements CommandHandlerInterface
{
    public function __construct(private readonly PdfLayoutSettingsRepositoryInterface $repository)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof CopyPdfLayout);

        $source = $this->repository->getForDocumentType($command->source);
        $sourceKeys = PdfLayoutBlueprint::allowedKeysFor($command->source);

        foreach ($command->targets as $targetType) {
            if ($targetType === $command->source) {
                continue;
            }
            $target = $this->repository->getForDocumentType($targetType);

            $positions = $target->positions();
            $hidden = $target->hiddenFlags();
            foreach (array_intersect(PdfLayoutBlueprint::allowedKeysFor($targetType), $sourceKeys) as $key) {
                $position = $source->get($key);
                if ($position !== null) {
                    $positions[$key] = $position;
                } else {
                    unset($positions[$key]);
                }
                $sourceHidden = $source->hiddenFlags();
                if (array_key_exists($key, $sourceHidden)) {
                    $hidden[$key] = $sourceHidden[$key];
                } else {
                    unset($hidden[$key]);
                }
            }
            $this->repository->saveForDocumentType($targetType, $positions, $hidden);

            if (InfoBlockSettings::supports($command->source) && InfoBlockSettings::supports($targetType)) {
                $this->repository->saveInfoBlock($targetType, new InfoBlockSettings(
                    lines: $target->infoBlock->lines,
                    style: $source->infoBlock->style,
                    heading: $target->infoBlock->heading,
                    numberInTitle: InfoBlockSettings::supportsNumberInTitle($targetType)
                        ? (InfoBlockSettings::supportsNumberInTitle($command->source) ? $source->infoBlock->numberInTitle : $target->infoBlock->numberInTitle)
                        : false,
                ));
            }
        }

        return null;
    }
}
