<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Knp;

use InvalidArgumentException;
use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuItem;

/**
 * A KnpMenu item whose children are kept by a key of their own, and not by their name. KnpMenu keeps the children by name, so two items
 * of a menu that are called the same (two "Contact", or two pages of the same title) would be one: the second replaces the first. The name
 * stays what the templates read (`item.name`), only the key under which the child is kept changes.
 *
 * @internal
 */
final class MenuLink extends MenuItem
{
    public function __construct(string $name, FactoryInterface $factory, private readonly string $key)
    {
        parent::__construct($name, $factory);
    }

    /** What the parent keeps the item under. */
    public function key(): string
    {
        return $this->key;
    }

    public function addChild($child, array $options = []): ItemInterface
    {
        if (!$child instanceof ItemInterface) {
            $child = $this->factory->createItem($child, $options);
        } elseif ($child->getParent() instanceof ItemInterface) {
            throw new InvalidArgumentException('Cannot add menu item as child, it already belongs to another menu (e.g. has a parent).');
        }

        $child->setParent($this);
        $this->children[$child instanceof self ? $child->key() : $child->getName()] = $child;

        return $child;
    }
}
