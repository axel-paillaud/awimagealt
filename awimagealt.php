<?php
/**
 * Module awimagealt
 * Generates SEO-friendly alt texts for product images.
 * Format: {REFERENCE} {PRODUCT_NAME} {BRAND} {SHOP_NAME}
 *
 * @author    Axelweb
 * @version   1.0.0
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AwImageAlt extends Module
{
    public function __construct()
    {
        $this->name = 'awimagealt';
        $this->version = '1.0.0';
        $this->author = 'Axelweb';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7.8',
            'max' => _PS_VERSION_,
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('AW Image Alt Generator', [], 'Modules.Awimagealt.Admin');
        $this->description = $this->trans(
            'Automatically generates SEO alt texts for product images when none is set.',
            [],
            'Modules.Awimagealt.Admin'
        );
    }

    public function install(): bool
    {
        return parent::install()
            && $this->registerHook('actionProductSave');
    }

    public function uninstall(): bool
    {
        return parent::uninstall();
    }

    /**
     * Fired on both product create and update.
     *
     * @param array $params ['id_product' => int, 'product' => Product]
     */
    public function hookActionProductSave(array $params): void
    {
        $idProduct = (int) ($params['id_product'] ?? 0);
        if ($idProduct <= 0) {
            return;
        }

        /** @var Product $product */
        $product = $params['product'] ?? new Product($idProduct);
        if (!Validate::isLoadedObject($product)) {
            return;
        }

        // Retrieve brand name (lang-agnostic)
        $brandName = '';
        if (!empty($product->id_manufacturer)) {
            $brandName = (string) Manufacturer::getNameById((int) $product->id_manufacturer);
        }

        // Get all image IDs for this product
        $imageIds = Db::getInstance()->executeS(
            'SELECT `id_image` FROM `' . _DB_PREFIX_ . 'image` WHERE `id_product` = ' . $idProduct
        );
        if (empty($imageIds)) {
            return;
        }

        $languages = Language::getLanguages(false);

        foreach ($languages as $lang) {
            $idLang = (int) $lang['id_lang'];
            $productName = $product->name[$idLang] ?? reset($product->name);

            // Build alt text: skip empty parts so there are no double spaces
            $parts = array_filter([
                trim((string) $product->reference),
                trim((string) $productName),
                trim($brandName),
                trim((string) Configuration::get('PS_SHOP_NAME')),
            ], static fn(string $v): bool => $v !== '');
            $alt = implode(' ', $parts);

            foreach ($imageIds as $row) {
                $idImage = (int) $row['id_image'];

                // Only fill if legend is currently empty
                $existing = Db::getInstance()->getValue(
                    'SELECT `legend` FROM `' . _DB_PREFIX_ . 'image_lang`
                    WHERE `id_image` = ' . $idImage . ' AND `id_lang` = ' . $idLang
                );

                if (!empty($existing)) {
                    continue;
                }

                Db::getInstance()->execute(
                    'INSERT INTO `' . _DB_PREFIX_ . 'image_lang` (`id_image`, `id_lang`, `legend`)
                    VALUES (' . $idImage . ', ' . $idLang . ', \'' . pSQL($alt) . '\')
                    ON DUPLICATE KEY UPDATE `legend` = \'' . pSQL($alt) . '\''
                );
            }
        }
    }
}
