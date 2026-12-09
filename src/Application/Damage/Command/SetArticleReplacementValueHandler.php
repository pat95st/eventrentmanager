<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Damage\ReplacementValueRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;

final class SetArticleReplacementValueHandler implements CommandHandlerInterface
{
    use ParsesDamageInput;

    public function __construct(
        private readonly ArticleRepositoryInterface $articles,
        private readonly ReplacementValueRepositoryInterface $replacementValues,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof SetArticleReplacementValue);

        if ($this->articles->findById($command->articleId) === null) {
            throw new NotFoundException('Artikel wurde nicht gefunden.');
        }
        $errors = [];
        $value = $this->parseAmount($command->value, 'replacement_value', $errors);
        if ($errors !== []) {
            throw new ValidationException(['replacement_value' => 'Bitte einen gültigen Wiederbeschaffungswert in Euro angeben.']);
        }
        $this->replacementValues->setForArticle($command->articleId, $value);

        return null;
    }
}
