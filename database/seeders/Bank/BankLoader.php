<?php

namespace Database\Seeders\Bank;

/**
 * Reads the question bank data files (database/seeders/Bank/data/*.php) and expands their
 * compact notation into QuestionnaireAuthoring specs.
 *
 * Question notation:
 *   k      key inside the domain (full key when it contains a dot)
 *   sub    subdomain key            t   type (single, scenario, multiple, scale, number, ranking, …)
 *   title  question text            topic  short noun phrase used in explanations
 *   help   description / example    why    purpose shown to members ("why we ask")
 *   o      options: value => label | value => [label, ordinal]
 *   scale  [min, max, min label, max label]      num  [min, max, step, unit]
 *   f      facets: S self, P preference, E expectation, I importance, F flexibility,
 *          C confidence, U undecided, D declined, X explanation   (default "S")
 *   fl     facet prompt overrides     w weight 1–5 (2)     imp default importance 1–3 (2)
 *   r      rule or list of rules:
 *            ['sim'|'comp', 'matrix', cells, opts]   ['sim'|'comp', 'ord', tolerance, cells]
 *            ['sim'|'comp', 'jac']   ['sim', 'rank', top]   ['comp', 'sum', target]   ['con']
 *          rule opts: left, right (facets), rk (right question key), share, combine, symmetric
 *   db     deal breaker allowed      req required      basic belongs to the basic questionnaire
 *   vis    visibility                sens sensitivity  max  max choices
 *   cond   [question key, operator, value, facet]     comp complementary question key
 */
final class BankLoader
{
    private const FACETS = [
        'S' => 'self', 'P' => 'preference', 'E' => 'expectation', 'I' => 'importance', 'F' => 'flexibility',
        'C' => 'confidence', 'U' => 'undecided', 'D' => 'declined', 'X' => 'explanation',
    ];

    /** @return list<array{domain: array, subdomains: array, questions: list<array>}> */
    public static function domains(): array
    {
        $files = glob(__DIR__.'/data/*.php');
        sort($files);

        return array_map(fn ($file) => self::expandDomain(require $file), $files);
    }

    private static function expandDomain(array $data): array
    {
        $domain = $data['domain'];
        $questions = [];
        foreach ($data['questions'] as $q) {
            $questions[] = self::expandQuestion($domain, $q);
        }

        return ['domain' => $domain, 'subdomains' => $data['subdomains'], 'questions' => $questions];
    }

    public static function expandQuestion(array $domain, array $q): array
    {
        $key = str_contains($q['k'], '.') ? $q['k'] : $domain['key'].'.'.$q['k'];
        $facets = array_map(fn ($letter) => self::FACETS[trim($letter)], explode(',', $q['f'] ?? 'S'));
        $primary = $q['primary'] ?? (collect(['self', 'preference', 'expectation'])->first(fn ($f) => in_array($f, $facets, true)) ?? 'self');
        $type = $q['t'];

        $options = [];
        foreach ($q['o'] ?? [] as $value => $label) {
            $options[] = is_array($label) ? [(string) $value, $label[0], $label[1]] : [(string) $value, $label];
        }

        $spec = [
            'key' => $key, 'domain' => $domain['key'], 'subdomain' => $q['sub'] ?? null, 'type' => $type,
            'title' => $q['title'], 'topic' => $q['topic'] ?? null, 'description' => $q['help'] ?? null, 'example' => $q['ex'] ?? null,
            'purpose' => $q['why'] ?? null, 'facets' => $facets, 'primary' => $primary, 'facet_labels' => $q['fl'] ?? null,
            'required' => $q['req'] ?? false, 'sensitivity' => $q['sens'] ?? ($domain['sensitivity'] ?? 'low'),
            'visibility' => $q['vis'] ?? (($q['sens'] ?? $domain['sensitivity'] ?? 'low') === 'high' ? 'private' : 'summary'),
            'dealbreaker' => $q['db'] ?? false, 'importance' => $q['imp'] ?? 2, 'weight' => $q['w'] ?? 2,
            'max_choices' => $q['max'] ?? null, 'complementary' => $q['comp'] ?? null, 'options' => $options,
            'basic' => $q['basic'] ?? false, 'cond' => $q['cond'] ?? null,
        ];
        if (isset($q['scale'])) {
            [$spec['min'], $spec['max'], $spec['min_label'], $spec['max_label']] = $q['scale'];
        }
        if (isset($q['num'])) {
            [$spec['min'], $spec['max'], $spec['step'], $spec['unit']] = $q['num'] + [null, null, null, null];
        }

        $rules = [];
        $raw = $q['r'] ?? [];
        foreach ($raw !== [] && is_string($raw[0]) ? [$raw] : $raw as $rule) {
            $rules[] = self::expandRule($rule, $facets, $primary);
        }
        $spec['rules'] = $rules;
        $spec['affects_score'] = $rules !== [];
        $spec['strategy'] = $rules === [] ? 'none' : $rules[0][0];

        return $spec;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string, 4: ?string, 5: array, 6: string, 7: float} */
    private static function expandRule(array $r, array $facets, string $primary): array
    {
        $strategy = ['sim' => 'similarity', 'comp' => 'complementarity', 'con' => 'constraint'][$r[0]];
        $opts = [];
        foreach ($r as $k => $v) {
            if (is_string($k)) {
                $opts[$k] = $v;
            }
        }
        $valueFacet = in_array('self', $facets, true) ? 'self' : (in_array('preference', $facets, true) ? 'preference' : $primary);

        [$method, $params] = match ($r[0] === 'con' ? 'contains' : $r[1]) {
            'contains' => ['contains', []],
            'matrix' => ['matrix', ['cells' => $r[2] ?? [], 'symmetric' => $opts['symmetric'] ?? true]],
            'ord' => ['ordinal', array_filter(['tolerance' => $r[2] ?? 0, 'cells' => $r[3] ?? null], fn ($v) => $v !== null)],
            'jac' => ['jaccard', []],
            'rank' => ['rank', ['top' => $r[2] ?? 0]],
            'sum' => ['sum_target', ['target' => $r[2] ?? 100]],
        };

        $left = $opts['left'] ?? ($strategy === 'constraint' ? 'expectation' : $primary);
        $right = $opts['right'] ?? ($strategy === 'constraint' ? $valueFacet : $primary);

        return [$strategy, $method, $left, $right, $opts['rk'] ?? null, $params, $opts['combine'] ?? ($strategy === 'constraint' ? 'min' : 'mean'), (float) ($opts['share'] ?? 1)];
    }
}
