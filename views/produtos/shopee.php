<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Session;
use App\Core\Url;

/** @var array<string, mixed> $produto */
/** @var int $productId */
/** @var string $searchUrl */
/** @var array<string, string> $errors */

$field = static fn (string $name, string $default = ''): string => Session::old('shopee_' . $name, $default);
?>
<section class="page-head">
    <div>
        <p class="eyebrow">Registro manual assistido</p>
        <h1>Pesquisar na Shopee</h1>
        <p class="lead">
            Produto: <strong><?= e((string) $produto['nome']) ?></strong>
            <?php if (!empty($produto['marca']) || !empty($produto['modelo'])): ?>
                · <?= e(implode(' · ', array_filter([
                    (string) ($produto['marca'] ?? ''),
                    (string) ($produto['modelo'] ?? ''),
                ]))) ?>
            <?php endif; ?>
        </p>
    </div>
    <a class="btn btn-line" href="<?= e(Url::to('/produtos/' . $productId . '/comparar')) ?>">Voltar ao comparador</a>
</section>

<section class="panel assisted-search-panel">
    <div>
        <h2>1. Confira os resultados na Shopee</h2>
        <p class="muted-cell">
            A busca abre em outra aba. O Price Hunter não lê a página; escolha o anúncio correto e volte para registrar os dados exibidos.
        </p>
        <a class="btn btn-gold" href="<?= e($searchUrl) ?>" target="_blank" rel="noopener noreferrer">
            <i class="bi bi-box-arrow-up-right"></i> Abrir busca pública da Shopee
        </a>
    </div>
</section>

<section class="panel">
    <header class="panel-head">
        <h2>2. Registre o anúncio conferido</h2>
        <p>Preencha com os valores visíveis no anúncio. Preço, cupons, estoque e frete podem mudar por CEP ou conta.</p>
    </header>
    <form method="post" action="<?= e(Url::to('/produtos/' . $productId . '/ofertas/shopee')) ?>" class="assisted-offer-form">
        <?= Csrf::field() ?>
        <div class="product-form-grid">
            <div class="product-form-wide">
                <label class="form-label" for="shopeeTitulo">Título do anúncio *</label>
                <input class="form-control<?= invalid_class($errors, 'shopee_titulo') ?>" id="shopeeTitulo" name="titulo" maxlength="255" value="<?= e($field('titulo')) ?>" required>
                <?= field_error($errors, 'shopee_titulo') ?>
            </div>
            <div class="product-form-wide">
                <label class="form-label" for="shopeeUrl">Link do anúncio na Shopee Brasil *</label>
                <input class="form-control<?= invalid_class($errors, 'shopee_url') ?>" type="url" id="shopeeUrl" name="url" maxlength="1000" placeholder="https://shopee.com.br/..." value="<?= e($field('url')) ?>" required>
                <?= field_error($errors, 'shopee_url') ?>
            </div>
            <div>
                <label class="form-label" for="shopeeLoja">Nome da loja/vendedor (opcional)</label>
                <input class="form-control<?= invalid_class($errors, 'shopee_loja') ?>" id="shopeeLoja" name="loja" maxlength="160" value="<?= e($field('loja')) ?>">
                <?= field_error($errors, 'shopee_loja') ?>
            </div>
            <div>
                <label class="form-label" for="shopeePreco">Preço do produto (R$) *</label>
                <input class="form-control<?= invalid_class($errors, 'shopee_preco') ?>" type="number" id="shopeePreco" name="preco" min="0.01" max="9999999999.99" step="0.01" inputmode="decimal" value="<?= e($field('preco')) ?>" required>
                <?= field_error($errors, 'shopee_preco') ?>
            </div>
            <div>
                <label class="form-label" for="shopeeFreteStatus">Frete *</label>
                <?php $freightStatus = $field('frete_status'); ?>
                <select class="form-select<?= invalid_class($errors, 'shopee_frete_status') ?>" id="shopeeFreteStatus" name="frete_status" required>
                    <option value="">Selecione o que foi verificado</option>
                    <option value="confirmado"<?= $freightStatus === 'confirmado' ? ' selected' : '' ?>>Valor confirmado</option>
                    <option value="gratis"<?= $freightStatus === 'gratis' ? ' selected' : '' ?>>Frete grátis confirmado</option>
                    <option value="desconhecido"<?= $freightStatus === 'desconhecido' ? ' selected' : '' ?>>Não consegui confirmar</option>
                    <option value="indisponivel"<?= $freightStatus === 'indisponivel' ? ' selected' : '' ?>>Indisponível para meu CEP</option>
                </select>
                <?= field_error($errors, 'shopee_frete_status') ?>
            </div>
            <div>
                <label class="form-label" for="shopeeFrete">Valor do frete (R$)</label>
                <input class="form-control<?= invalid_class($errors, 'shopee_frete') ?>" type="number" id="shopeeFrete" name="frete" min="0" max="9999999999.99" step="0.01" inputmode="decimal" value="<?= e($field('frete')) ?>" aria-describedby="shopeeFreteHelp">
                <small class="form-text" id="shopeeFreteHelp">Obrigatório quando selecionar “Valor confirmado”. Para frete grátis, selecione a opção correspondente.</small>
                <?= field_error($errors, 'shopee_frete') ?>
            </div>
            <div>
                <label class="form-label" for="shopeeDesconto">Desconto aplicado (R$)</label>
                <input class="form-control<?= invalid_class($errors, 'shopee_desconto') ?>" type="number" id="shopeeDesconto" name="desconto" min="0" max="9999999999.99" step="0.01" inputmode="decimal" value="<?= e($field('desconto', '0.00')) ?>">
                <?= field_error($errors, 'shopee_desconto') ?>
            </div>
            <div>
                <label class="form-label" for="shopeeCondicao">Condição do produto *</label>
                <?php $condition = $field('condicao'); ?>
                <select class="form-select<?= invalid_class($errors, 'shopee_condicao') ?>" id="shopeeCondicao" name="condicao" required>
                    <option value="">Selecione o que foi verificado</option>
                    <option value="novo"<?= $condition === 'novo' ? ' selected' : '' ?>>Novo</option>
                    <option value="usado"<?= $condition === 'usado' ? ' selected' : '' ?>>Usado</option>
                    <option value="recondicionado"<?= $condition === 'recondicionado' ? ' selected' : '' ?>>Recondicionado</option>
                    <option value="desconhecido"<?= $condition === 'desconhecido' ? ' selected' : '' ?>>Não informado</option>
                </select>
                <?= field_error($errors, 'shopee_condicao') ?>
            </div>
            <div>
                <label class="form-label" for="shopeeDisponibilidade">Disponibilidade *</label>
                <?php $availability = $field('disponibilidade'); ?>
                <select class="form-select<?= invalid_class($errors, 'shopee_disponibilidade') ?>" id="shopeeDisponibilidade" name="disponibilidade" required>
                    <option value="">Selecione o que foi verificado</option>
                    <option value="disponivel"<?= $availability === 'disponivel' ? ' selected' : '' ?>>Disponível para compra</option>
                    <option value="indisponivel"<?= $availability === 'indisponivel' ? ' selected' : '' ?>>Indisponível</option>
                    <option value="sob_consulta"<?= $availability === 'sob_consulta' ? ' selected' : '' ?>>Precisa confirmar</option>
                </select>
                <?= field_error($errors, 'shopee_disponibilidade') ?>
            </div>
            <div class="product-form-wide">
                <label class="comparison-confirm">
                    <input type="checkbox" name="confirmar_produto" value="1" required<?= Session::old('shopee_confirmar_produto') === '1' ? ' checked' : '' ?>>
                    <span>Confirmei que o anúncio corresponde ao produto cadastrado e revisei manualmente preço, condição e disponibilidade.</span>
                </label>
                <?= field_error($errors, 'shopee_confirmar_produto') ?>
            </div>
        </div>
        <div class="product-submit">
            <button class="btn btn-gold" type="submit">Salvar oferta conferida</button>
            <a class="btn btn-line" href="<?= e(Url::to('/produtos/' . $productId . '/comparar')) ?>">Cancelar</a>
        </div>
    </form>
</section>
