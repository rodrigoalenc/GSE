<?php

/** @param list<array<string,mixed>> $products */
return static function (array $products, string $selected = ''): void {
    foreach ($products as $product) {
        $id = (string)$product['id'];
        $name = (string)$product['nome'];
        $brand = (string)$product['marca'];
        $unit = (string)$product['unidade'];
        $label = $name.($brand !== '' ? ' · '.$brand : '').' · '.$unit;
        ?>
        <option value="<?= e($id) ?>" data-name="<?= e($name) ?>" data-brand="<?= e($brand) ?>" data-unit="<?= e($unit) ?>"<?= $id === $selected ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php
    }
};
