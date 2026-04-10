<?php

declare(strict_types=1);

namespace App\Support;

final class Validator
{
    public static function validate(array $input, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $input[$field] ?? null;

            foreach ($fieldRules as $rule) {
                if ($rule === 'required' && ($value === null || $value === '')) {
                    $errors[$field][] = 'Campo obrigatorio.';
                }

                if ($value === null || $value === '') {
                    continue;
                }

                if ($rule === 'phone' && !preg_match('/^\(?\d{2}\)?\s?\d{4,5}-?\d{4}$/', (string) $value)) {
                    $errors[$field][] = 'Telefone invalido.';
                }

                if ($rule === 'cpf' && !preg_match('/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/', (string) $value)) {
                    $errors[$field][] = 'CPF invalido.';
                }

                if ($rule === 'cnpj' && !preg_match('/^\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}$/', (string) $value)) {
                    $errors[$field][] = 'CNPJ invalido.';
                }
            }
        }

        return $errors;
    }
}
