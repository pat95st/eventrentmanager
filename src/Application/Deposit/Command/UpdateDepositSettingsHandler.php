<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Deposit\DepositIssuePolicy;
use App\Domain\Deposit\DepositSettings;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Deposit\DepositTypeRule;
use App\Domain\Exception\ValidationException;

final class UpdateDepositSettingsHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;

    public function __construct(private readonly DepositSettingsRepositoryInterface $settings)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateDepositSettings);

        $errors = [];
        $policy = DepositIssuePolicy::tryFrom($command->issuePolicy);
        if ($policy === null) {
            $errors['issue_policy'] = 'Bitte ein Verhalten bei der Ausgabe wählen.';
        }
        $private = $this->rule($command->private, 'private', $errors);
        $business = $this->rule($command->business, 'business', $errors);
        $note = $this->nullIfBlank($command->documentNote);
        if ($note !== null && mb_strlen($note) > 500) {
            $errors['document_note'] = 'Der Hinweistext darf höchstens 500 Zeichen lang sein.';
        }
        $hint = $this->nullIfBlank($command->refundHint);
        if ($hint !== null && mb_strlen($hint) > 500) {
            $errors['refund_hint'] = 'Der Hinweistext darf höchstens 500 Zeichen lang sein.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->settings->save(new DepositSettings($command->enabled, $policy, $private, $business, $note, $hint));

        return null;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $errors
     */
    private function rule(array $input, string $prefix, array &$errors): DepositTypeRule
    {
        $amount = fn (string $key) => $this->parseAmount(is_scalar($input[$key] ?? null) ? (string) $input[$key] : null, $prefix . '_' . $key, $errors);
        $rule = new DepositTypeRule(
            required: !empty($input['required']),
            fixedAmount: $amount('fixed_amount'),
            rounding: $amount('rounding'),
            minAmount: $amount('min_amount'),
            maxAmount: $amount('max_amount'),
        );
        if ($rule->minAmount !== null && $rule->maxAmount !== null && (float) $rule->minAmount > (float) $rule->maxAmount) {
            $errors[$prefix . '_max_amount'] = 'Der Höchstbetrag muss mindestens so groß wie der Mindestbetrag sein.';
        }

        return $rule;
    }
}
