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
use Austral\FormBundle\Field\TextField;

/**
 * Austral Page Admin of the tests.
 *
 * Admin of the module "page" of the test application, a translated entity: a field of the entity (name) and the
 * translated fields (title, content), as EmailTemplateAdmin of email-bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PageAdmin extends Admin
{
  /**
   * {@inheritDoc}
   */
  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()
      ->add(TextField::create('name'))
      ->add(TextField::create('title', ['required' => true]))
      ->add(TextField::create('content'));
  }
}
