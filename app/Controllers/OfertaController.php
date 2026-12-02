<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Redirect;
use App\Core\Session;
use App\Core\View;
use App\Models\Oferta;
use App\Models\Produto;

final class OfertaController
{
    private const FREIGHT_STATUSES = ['confirmado', 'gratis', 'indisponivel', 'desconhecido'];
    private const CONDITIONS = ['novo', 'usado', 'recondicionado', 'desconhecido'];
    private const AVAILABILITY = ['disponivel', 'indisponivel', 'sob_consulta'];

    public function shopee(string $id): void
    {
        $productId = $this->parseId($id);
        $userId = $this->userId();
        $product = $productId === null ? null : Produto::encontrarDoUsuario($productId, $userId);
        if ($product === null) {
            $this->notFound();
        }

        $keywords = implode(' ', array_filter([
            (string) ($product['nome'] ?? ''),
            (string) ($product['marca'] ?? ''),
            (string) ($product['modelo'] ?? ''),
            (string) ($product['ean'] ?? ''),
            (string) ($product['sku'] ?? ''),
        ]));
        $searchUrl = 'https://shopee.com.br/search?' . http_build_query(
            ['keyword' => mb_substr($keywords, 0, 180)],
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        View::render('produtos/shopee', [
            'title' => 'Registrar oferta da Shopee',
            'produto' => $product,
            'productId' => $productId,
            'searchUrl' => $searchUrl,
        ]);
    }

    public function registrarShopee(string $id): void
    {
        $productId = $this->parseId($id);
        $userId = $this->userId();
        $product = $productId === null ? null : Produto::encontrarDoUsuario($productId, $userId);
        if ($product === null) {
            $this->notFound();
        }

        $data = [];
        foreach (['titulo', 'url', 'loja', 'preco', 'frete', 'frete_status', 'desconto', 'condicao', 'disponibilidade'] as $field) {
            $value = $_POST[$field] ?? '';
            $data[$field] = is_string($value) ? trim($value) : '';
        }

        $errors = [];
        if ($data['titulo'] === '' || mb_strlen($data['titulo']) > 255) {
            $errors['shopee_titulo'] = 'Informe o título do anúncio, com até 255 caracteres.';
        }
        if (mb_strlen($data['loja']) > 160) {
            $errors['shopee_loja'] = 'O nome da loja pode ter até 160 caracteres.';
        }
        if (!$this->validPrice($data['preco'], false)) {
            $errors['shopee_preco'] = 'Informe um preço maior que zero, com até duas casas decimais.';
        }
        if (!in_array($data['frete_status'], self::FREIGHT_STATUSES, true)) {
            $errors['shopee_frete_status'] = 'Selecione como o frete foi verificado.';
        }
        if ($data['frete_status'] === 'confirmado' && !$this->validPrice($data['frete'], true)) {
            $errors['shopee_frete'] = 'Informe o valor do frete confirmado.';
        }
        if (!$this->validPrice($data['desconto'], true)) {
            $errors['shopee_desconto'] = 'Informe um desconto válido ou use 0.00.';
        } elseif (
            $this->validPrice($data['preco'], false)
            && $this->toCents($data['desconto']) > $this->toCents($data['preco'])
        ) {
            $errors['shopee_desconto'] = 'O desconto não pode superar o preço do produto.';
        }
        if (!in_array($data['condicao'], self::CONDITIONS, true)) {
            $errors['shopee_condicao'] = 'Selecione a condição do produto.';
        }
        if (!in_array($data['disponibilidade'], self::AVAILABILITY, true)) {
            $errors['shopee_disponibilidade'] = 'Selecione a disponibilidade vista no anúncio.';
        }
        if (!$this->isShopeeUrl($data['url'])) {
            $errors['shopee_url'] = 'Informe o link HTTPS do anúncio na Shopee Brasil.';
        }
        if (($_POST['confirmar_produto'] ?? '') !== '1') {
            $errors['shopee_confirmar_produto'] = 'Confirme que você verificou o produto e os dados do anúncio.';
        }

        if ($errors !== []) {
            $this->returnToForm(
                $productId,
                $data,
                $errors,
                ($_POST['confirmar_produto'] ?? '') === '1'
            );
        }

        try {
            Oferta::registrarShopeeManual($productId, $userId, [
                'titulo' => $data['titulo'],
                'url' => $data['url'],
                'loja' => $data['loja'] !== '' ? $data['loja'] : 'Shopee',
                'preco' => $data['preco'],
                'frete' => $data['frete_status'] === 'confirmado'
                    ? $data['frete']
                    : ($data['frete_status'] === 'gratis' ? '0.00' : null),
                'frete_status' => $data['frete_status'],
                'desconto' => $data['desconto'] !== '' ? $data['desconto'] : '0.00',
                'condicao' => $data['condicao'],
                'disponibilidade' => $data['disponibilidade'],
                'moeda' => 'BRL',
                'atributos' => [],
            ]);
        } catch (\InvalidArgumentException $exception) {
            $errorField = str_contains(mb_strtolower($exception->getMessage()), 'desconto')
                ? 'shopee_desconto'
                : 'shopee_preco';
            $this->returnToForm($productId, $data, [$errorField => $exception->getMessage()], true);
        }

        Session::flash('success', 'Oferta registrada com os dados conferidos manualmente. Confira a data da última verificação.');
        Redirect::to('/produtos/' . $productId . '/comparar');
    }

    private function validPrice(string $value, bool $allowZero): bool
    {
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $value) !== 1) {
            return false;
        }

        return $allowZero || preg_match('/[1-9]/', $value) === 1;
    }

    private function toCents(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    /**
     * @param array<string, string> $data
     * @param array<string, string> $errors
     */
    private function returnToForm(int $productId, array $data, array $errors, bool $confirmed): never
    {
        $oldInput = [];
        foreach ($data as $field => $value) {
            $oldInput['shopee_' . $field] = $value;
        }
        $oldInput['shopee_confirmar_produto'] = $confirmed ? '1' : '';
        Session::flashInput($oldInput);
        Session::flashErrors($errors);
        Redirect::to('/produtos/' . $productId . '/shopee');
    }

    private function isShopeeUrl(string $url): bool
    {
        if (
            $url === ''
            || strlen($url) > 1000
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            return false;
        }

        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && ($host === 'shopee.com.br' || str_ends_with($host, '.shopee.com.br'))
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    private function parseId(string $id): ?int
    {
        $parsed = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return is_int($parsed) ? $parsed : null;
    }

    private function userId(): int
    {
        $id = Auth::id();
        if ($id === null) {
            Redirect::to('/login');
        }

        return $id;
    }

    private function notFound(): never
    {
        http_response_code(404);
        View::render('errors/404', [
            'title' => 'Produto não encontrado',
            'message' => 'O produto não existe ou não está disponível para esta conta.',
        ]);
        exit;
    }
}
