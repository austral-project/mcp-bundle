<?php

/*
 * This file is part of the Austral Mcp Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\McpBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\PasswordField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Field\WysiwygField;

/**
 * Austral News Admin of the tests.
 *
 * Admin of the module "news" of the test application: its form gives the fields exposed to the AI.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class NewsAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()
      ->add(TextField::create('title', ['helper' => 'Title of the news', 'required' => true]))
      ->add(TextField::create('subtitle', ['mcp_description' => 'Shown under the title']))
      ->add(WysiwygField::create('content', ['wysiwyg_options' => ['tagStyles' => ['p' => 'color']]]))
      ->add(SwitchField::create('published'))
      ->add(ChoiceField::create('category', ['Sport' => 'sport', 'Culture' => 'culture']))
      ->add(NumberField::create('views', ['integer' => true]))
      ->add(DateField::create('publishedAt', ['date_format' => 'yyyy-MM-dd']))
      ->add(PasswordField::create('accessCode', ['repeat' => false]))
      ->add(TextField::create('secret'));
  }
}
