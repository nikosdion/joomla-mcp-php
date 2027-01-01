<?php
/**
 * @package   joomla-mcp-php
 * @copyright (c) 2026-2027 Nicholas K. Dionysopoulos
 * @license   AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace Dionysopoulos\Mcp4Joomla\Utility;

trait FieldContextTrait
{
	/**
	 * Returns the name Joomla stores for the context we have in the URL, or null if we do not know it.
	 *
	 * Joomla before 6.2.3 does not take it from the URL. It stored new fields and groups without a context, where nothing
	 * finds them, and then replied that they do not exist.
	 */
	private function getFieldContext(string $context): ?string
	{
		return match ($context)
		{
			'content/articles'    => 'com_content.article',
			'content/categories'  => 'com_content.categories',
			'contacts/contact'    => 'com_contact.contact',
			'contacts/mail'       => 'com_contact.mail',
			'contacts/categories' => 'com_contact.categories',
			'users'               => 'com_users.user',
			default               => null,
		};
	}

	/**
	 * Refuses a context which would change the address into that of something else, such as "groups/users" for a field.
	 *
	 * This is not a list of the contexts we know, because other extensions have their own.
	 */
	private function checkFieldContext(string $context): void
	{
		if (!preg_match('#^(?!groups(/|$))[a-z0-9_.-]+(/[a-z0-9_.-]+)*$#iD', $context))
		{
			throw new \RuntimeException('The context must be like "content/articles" or "users".');
		}
	}
}
