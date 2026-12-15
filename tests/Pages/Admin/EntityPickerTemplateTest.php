<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');

class EntityPickerTemplateTest extends TestBase
{
    public function testRendersALabelledDialogThatSubmitsNothingItself(): void
    {
        $document = $this->render(id: 'addEntityPicker');

        $dialog = $document->querySelector('dialog#addEntityPicker');
        $this->assertNotNull($dialog);
        $this->assertSame('addEntityPickerTitle', $dialog->getAttribute('aria-labelledby'));
        $this->assertSame('addEntityPickerHint', $dialog->getAttribute('aria-describedby'));
        $this->assertNotNull($document->querySelector('#addEntityPickerTitle[data-entity-picker="title"]'));
        $this->assertSame('EntityPickerNoneMeansAll', $document->querySelector('#addEntityPickerHint')?->textContent);

        $search = $document->querySelector('#addEntityPickerSearch');
        $this->assertNotNull($search);
        $this->assertSame('search', $search->getAttribute('type'));
        $this->assertNotNull($document->querySelector('label[for="addEntityPickerSearch"]'));
        $this->assertNotNull($document->querySelector('[role="status"] > [data-entity-picker="message"]'));

        // The only named inputs are the radios of the filter: the form gets the
        // choice from the field on "Update", and the dialog is outside the form
        foreach ($dialog->querySelectorAll('[name]') as $named) {
            $this->assertSame('radio', $named->getAttribute('type'));
            $this->assertSame('addEntityPickerFilter', $named->getAttribute('name'));
        }

        // A button that dismisses a Bootstrap modal would close the modal around the picker
        $this->assertNull($dialog->querySelector('[data-bs-dismiss]'));
        foreach ($dialog->querySelectorAll('button') as $button) {
            $this->assertSame('button', $button->getAttribute('type'));
        }
    }

    public function testUsesTheFilterOfTheResourceGroupsDialog(): void
    {
        $dialog = $this->render(id: 'editEntityPicker')->querySelector('dialog');
        $this->assertNotNull($dialog);

        $filters = [];
        foreach ($dialog->querySelectorAll('.btn-group input.btn-check') as $radio) {
            $filters[$radio->getAttribute('value')] = trim($dialog->querySelector('label[for="' . $radio->getAttribute('id') . '"]')->textContent);
        }
        $this->assertSame(['all' => 'All', 'selected' => 'Selected', 'not-selected' => 'NotSelected'], $filters);
        $this->assertNotNull($dialog->querySelector('.modal-body.selection-body > .selection-list'));
    }

    /**
     * {translate} runs every string through sprintf, even without arguments:
     * a "%s" in these messages would fail or disappear.
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['en_us', 'Selected', 'Loading…'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['es', 'Seleccionados', 'Cargando…'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['fr_fr', 'Sélectionnées', 'Chargement…'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['de_de', 'Ausgewählt', 'Wird geladen…'])]
    public function testPassesTheTranslatedMessagesToTheScript(string $language, string $selected, string $loading): void
    {
        Resources::SetInstance(null);
        $resources = Resources::GetInstance();
        $this->assertTrue($resources->SetLanguage($language));

        $dialog = $this->render(id: 'addEntityPicker', resources: $resources)->querySelector('dialog');
        $this->assertNotNull($dialog);

        $this->assertSame($selected, $dialog->getAttribute('data-message-selected'));
        $this->assertSame($loading, $dialog->getAttribute('data-message-loading'));
        $this->assertNotSame('', $dialog->getAttribute('data-message-load-error'));
        $this->assertNotSame('', $dialog->getAttribute('data-message-empty'));
    }

    public function testRendersAFieldLabelledByItsTitleAndItsChoice(): void
    {
        $page = new SmartyPage();
        $html = $page->fetch(template: 'string:{include file="Admin/Attributes/entity_picker_field.tpl"'
            . ' id="appliesTo" inputsId="addAttributeEntityIds" titleKey="AppliesTo"'
            . ' formName=FormKeys::ATTRIBUTE_ENTITY}');
        $document = Dom\HTMLDocument::createFromString(source: $html, options: LIBXML_NOERROR);

        $button = $document->querySelector('button#appliesTo');
        $this->assertNotNull($button);
        $this->assertSame('button', $button->getAttribute('type'));
        $this->assertSame('dialog', $button->getAttribute('aria-haspopup'));
        // The button's name is the title, then the entities it shows
        $this->assertSame('appliesToLabel appliesTo', $button->getAttribute('aria-labelledby'));
        $this->assertSame('AppliesTo', $document->querySelector('#appliesToLabel')?->textContent);
        $this->assertSame('AppliesTo', $button->getAttribute('data-entity-picker-title'));
        $this->assertSame('All', $button->textContent);
        $this->assertSame(
            FormKeys::ATTRIBUTE_ENTITY . '[]',
            $document->querySelector('#addAttributeEntityIds')?->getAttribute('data-form-name')
        );
    }

    private function render(string $id, ?Resources $resources = null): Dom\HTMLDocument
    {
        $page = new SmartyPage(resources: $resources);
        $page->assign(tpl_var: 'id', value: $id);

        return Dom\HTMLDocument::createFromString(
            source: $page->fetch(template: 'Admin/Attributes/entity_picker.tpl'),
            options: LIBXML_NOERROR
        );
    }
}
