<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Integrations\OfferNormalizer;
use PDO;
use Throwable;

final class Oferta
{
    /** @return list<array<string, mixed>> */
    public static function listarDoProduto(int $produtoId, int $usuarioId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT o.id, o.titulo, o.loja, o.vendedor, o.condicao, o.preco, o.frete,
                    o.frete_status, o.desconto, o.preco_total, o.disponibilidade, o.url,
                    o.moeda, o.correspondencia_score, o.atributos_match, o.ultima_vista_em,
                    m.codigo AS marketplace_codigo, m.nome AS marketplace_nome
             FROM ofertas o
             INNER JOIN produtos p
                ON p.id = o.produto_id AND p.usuario_id = o.usuario_id
             INNER JOIN marketplaces m ON m.id = o.marketplace_id
             WHERE p.id = :produto_id
               AND p.usuario_id = :usuario_id
               AND o.produto_id = :produto_filtro
               AND o.usuario_id = :usuario_filtro
               AND o.ativa = 1'
        );
        $stmt->execute([
            'produto_id' => $produtoId,
            'usuario_id' => $usuarioId,
            'produto_filtro' => $produtoId,
            'usuario_filtro' => $usuarioId,
        ]);

        /** @var list<array<string, mixed>> $offers */
        $offers = $stmt->fetchAll();

        return $offers;
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function registrarShopeeManual(int $produtoId, int $usuarioId, array $input): int
    {
        $offer = OfferNormalizer::normalize($input);
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $product = $pdo->prepare(
                'SELECT id FROM produtos
                 WHERE id = :produto_id AND usuario_id = :usuario_id
                 FOR UPDATE'
            );
            $product->execute(['produto_id' => $produtoId, 'usuario_id' => $usuarioId]);
            if ($product->fetchColumn() === false) {
                throw new \RuntimeException('O produto não existe ou não pertence a esta conta.');
            }

            $marketplace = $pdo->prepare(
                'SELECT id FROM marketplaces WHERE codigo = :codigo LIMIT 1'
            );
            $marketplace->execute(['codigo' => 'shopee']);
            $marketplaceId = $marketplace->fetchColumn();
            if ($marketplaceId === false) {
                throw new \RuntimeException('A Shopee não está cadastrada como fonte de ofertas.');
            }

            $verifiedAt = date('Y-m-d H:i:s');
            $hash = hash('sha256', $offer['url']);
            $externalId = 'manual-' . substr($hash, 0, 40);
            $match = json_encode([
                'metodo' => 'manual',
                'confirmado_pelo_usuario' => true,
                'consultado_em' => $verifiedAt,
            ], JSON_THROW_ON_ERROR);

            $upsert = $pdo->prepare(
                'INSERT INTO ofertas (
                    produto_id, usuario_id, marketplace_id, id_externo, titulo, loja, vendedor,
                    condicao, preco, frete, frete_status, desconto, preco_total, disponibilidade,
                    url, imagem, moeda, hash_oferta, correspondencia_score, atributos_match,
                    ativa, primeira_vista_em, ultima_vista_em
                 ) VALUES (
                    :produto_id, :usuario_id, :marketplace_id, :id_externo, :titulo, :loja, :vendedor,
                    :condicao, :preco, :frete, :frete_status, :desconto, :preco_total, :disponibilidade,
                    :url, :imagem, :moeda, :hash_oferta, :correspondencia_score, :atributos_match,
                    1, :primeira_vista_em, :ultima_vista_em
                 )
                 ON DUPLICATE KEY UPDATE
                    usuario_id = :update_usuario_id,
                    marketplace_id = :update_marketplace_id,
                    id_externo = :update_id_externo,
                    titulo = :update_titulo,
                    loja = :update_loja,
                    vendedor = :update_vendedor,
                    condicao = :update_condicao,
                    preco = :update_preco,
                    frete = :update_frete,
                    frete_status = :update_frete_status,
                    desconto = :update_desconto,
                    preco_total = :update_preco_total,
                    disponibilidade = :update_disponibilidade,
                    url = :update_url,
                    imagem = :update_imagem,
                    moeda = :update_moeda,
                    correspondencia_score = :update_correspondencia_score,
                    atributos_match = :update_atributos_match,
                    ativa = 1,
                    ultima_vista_em = :update_consultado_em'
            );

            $params = [
                'produto_id' => $produtoId,
                'usuario_id' => $usuarioId,
                'marketplace_id' => (int) $marketplaceId,
                'id_externo' => $externalId,
                'titulo' => $offer['titulo'],
                'loja' => $offer['loja'],
                'vendedor' => $offer['vendedor'],
                'condicao' => $offer['condicao'],
                'preco' => $offer['preco'],
                'frete' => $offer['frete'],
                'frete_status' => $offer['frete_status'],
                'desconto' => $offer['desconto'],
                'preco_total' => $offer['preco_total'],
                'disponibilidade' => $offer['disponibilidade'],
                'url' => $offer['url'],
                'imagem' => $offer['imagem'],
                'moeda' => $offer['moeda'],
                'hash_oferta' => $hash,
                'correspondencia_score' => '100.00',
                'atributos_match' => $match,
                'primeira_vista_em' => $verifiedAt,
                'ultima_vista_em' => $verifiedAt,
            ];
            $params += [
                'update_usuario_id' => $usuarioId,
                'update_marketplace_id' => (int) $marketplaceId,
                'update_id_externo' => $externalId,
                'update_titulo' => $offer['titulo'],
                'update_loja' => $offer['loja'],
                'update_vendedor' => $offer['vendedor'],
                'update_condicao' => $offer['condicao'],
                'update_preco' => $offer['preco'],
                'update_frete' => $offer['frete'],
                'update_frete_status' => $offer['frete_status'],
                'update_desconto' => $offer['desconto'],
                'update_preco_total' => $offer['preco_total'],
                'update_disponibilidade' => $offer['disponibilidade'],
                'update_url' => $offer['url'],
                'update_imagem' => $offer['imagem'],
                'update_moeda' => $offer['moeda'],
                'update_correspondencia_score' => '100.00',
                'update_atributos_match' => $match,
                'update_consultado_em' => $verifiedAt,
            ];

            $upsert->execute($params);

            $findOffer = $pdo->prepare(
                'SELECT id FROM ofertas
                 WHERE produto_id = :produto_id AND hash_oferta = :hash_oferta
                 LIMIT 1'
            );
            $findOffer->execute(['produto_id' => $produtoId, 'hash_oferta' => $hash]);
            $offerId = $findOffer->fetchColumn();
            if ($offerId === false) {
                throw new \RuntimeException('Não foi possível localizar a oferta salva.');
            }

            self::registrarHistorico($pdo, (int) $offerId, $produtoId, $usuarioId, (int) $marketplaceId, $offer, $verifiedAt);
            $pdo->commit();

            return (int) $offerId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $offer
     */
    private static function registrarHistorico(
        PDO $pdo,
        int $offerId,
        int $productId,
        int $userId,
        int $marketplaceId,
        array $offer,
        string $verifiedAt
    ): void {
        $history = $pdo->prepare(
            'INSERT INTO historico_precos (
                oferta_id, produto_id, usuario_id, marketplace_id, loja, vendedor,
                preco, frete, desconto, preco_total, frete_status, disponibilidade, consultado_em
             ) VALUES (
                :oferta_id, :produto_id, :usuario_id, :marketplace_id, :loja, :vendedor,
                :preco, :frete, :desconto, :preco_total, :frete_status, :disponibilidade, :consultado_em
             )'
        );
        $history->execute([
            'oferta_id' => $offerId,
            'produto_id' => $productId,
            'usuario_id' => $userId,
            'marketplace_id' => $marketplaceId,
            'loja' => $offer['loja'],
            'vendedor' => $offer['vendedor'],
            'preco' => $offer['preco'],
            'frete' => $offer['frete'],
            'desconto' => $offer['desconto'],
            'preco_total' => $offer['preco_total'],
            'frete_status' => $offer['frete_status'],
            'disponibilidade' => $offer['disponibilidade'],
            'consultado_em' => $verifiedAt,
        ]);
    }
}
