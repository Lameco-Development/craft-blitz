<?php

namespace lameco\blitz\controllers;

use Craft;
use craft\web\Controller;
use lameco\blitz\helpers\SettingsForm;
use lameco\blitz\Plugin;
use yii\db\Exception as DbException;
use yii\web\Response;

/**
 * Edits the stored query string exclusions. Admin-only, also where allowAdminChanges is off, because
 * the values live in the database per environment rather than in project config.
 */
class SettingsController extends Controller
{
    public function actionIndex(): Response
    {
        $this->requireAdmin(false);

        $plugin = Plugin::getInstance();

        return $this->_render($plugin->storedSettings(), [], $plugin->settingsStore->isUnreadable());
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $this->requireAdmin(false);

        $request = Craft::$app->getRequest();
        $form = SettingsForm::clean(
            $request->getBodyParam('globalQueryStringParams'),
            $request->getBodyParam('sectionQueryStringParams'),
            array_column($this->_sectionOptions(), 'value'),
        );

        if ($form['errors'] !== []) {
            $this->setFailFlash('Couldn’t save the settings.');

            return $this->_renderFailedSave($form['settings'], $form['errors']);
        }

        try {
            Plugin::getInstance()->settingsStore->save($form['settings']);
        } catch (DbException $exception) {
            Craft::error('Could not save the Blitz query string exclusions: ' . $exception->getMessage(), __METHOD__);
            $this->setFailFlash('Couldn’t save the settings. If the plugin was just updated, run `php craft up` first.');

            return $this->_renderFailedSave($form['settings'], []);
        }

        $this->setSuccessFlash('Settings saved. Pages already cached with a newly excluded parameter stay cached until the Blitz cache is cleared or refreshed.');

        return $this->redirectToPostedUrl();
    }

    /**
     * Shows the posted values again, refused names included, so a second submit cannot silently drop
     * them, with the stored row's real state, since nothing was saved.
     *
     * @param array<array-key, mixed> $posted
     * @param list<string> $errors
     */
    private function _renderFailedSave(array $posted, array $errors): Response
    {
        $store = Plugin::getInstance()->settingsStore;

        try {
            $store->load();
            $unreadable = $store->isUnreadable();
        } catch (DbException) {
            // The fail flash already reports the database problem that stopped the save.
            $unreadable = false;
        }

        return $this->_render($posted, $errors, $unreadable);
    }

    /**
     * @param array<array-key, mixed> $stored
     * @param list<string> $errors
     */
    private function _render(array $stored, array $errors, bool $unreadable): Response
    {
        $rows = SettingsForm::tableRows(
            is_array($stored['sectionQueryStringParams'] ?? null) ? $stored['sectionQueryStringParams'] : [],
        );
        $global = $stored['globalQueryStringParams'] ?? '';

        return $this->renderTemplate('_craft-blitz/index', [
            // The text field escapes its value; the table rows are encoded by tableRows().
            'globalQueryStringParams' => is_string($global) ? $global : '',
            'tableRows' => $rows,
            'file' => Plugin::getInstance()->fileSettings(),
            'sectionOptions' => SettingsForm::selectOptions($this->_sectionOptions(), $rows),
            'errors' => $errors,
            'unreadable' => $unreadable,
        ]);
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function _sectionOptions(): array
    {
        $options = [];

        foreach (Craft::$app->getEntries()->getAllSections() as $section) {
            foreach ($section->getEntryTypes() as $entryType) {
                $label = $section->name === $entryType->name
                    ? $section->name
                    : sprintf('%s (%s)', $section->name, $entryType->name);
                $options[] = ['label' => $label, 'value' => $section->handle . ':' . $entryType->handle];
            }
        }

        return $options;
    }
}
