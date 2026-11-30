<?php

namespace lameco\blitz\controllers;

use Craft;
use craft\web\Controller;
use lameco\blitz\helpers\SettingsForm;
use lameco\blitz\Plugin;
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

        if ($form['errors'] !== [] || !Plugin::getInstance()->settingsStore->save($form['settings'])) {
            $this->setFailFlash('Couldn’t save the settings.');

            return $this->_render($form['settings'], $form['errors'], false);
        }

        $this->setSuccessFlash('Settings saved. Pages already cached with a newly excluded parameter stay cached until the Blitz cache is cleared or refreshed.');

        return $this->redirectToPostedUrl();
    }

    /**
     * @param array<array-key, mixed> $stored
     * @param list<string> $errors
     */
    private function _render(array $stored, array $errors, bool $unreadable): Response
    {
        return $this->renderTemplate('_craft-blitz/index', [
            'stored' => $stored,
            'file' => Plugin::getInstance()->fileSettings(),
            'sectionOptions' => $this->_sectionOptions(),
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
