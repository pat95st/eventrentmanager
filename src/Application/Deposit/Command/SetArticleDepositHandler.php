<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Deposit\ArticleDepositRepositoryInterface;
use App\Domain\Exception\ValidationException;

final class SetArticleDepositHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;

    public function __construct(private readonly ArticleDepositRepositoryInterface $articleDeposits)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof SetArticleDeposit);

        $errors = [];
        $amount = $this->parseAmount($command->amount, 'deposit_amount', $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->articleDeposits->setForArticle($command->articleId, $amount !== null && (float) $amount > 0 ? $amount : null);

        return null;
    }
}
