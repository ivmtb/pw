# Validation

Checks the data that apps send to custom API endpoints before the endpoint uses it. Each
field gets a short rule string:

```php
$data = $modules->get('Validation')->validate($body, [
	'email' => 'required|email',
	'qty'   => 'required|integer|min:1',
]);
```

When something is wrong, the request is stopped with status 422 and one message per field
(`"email": "Must be a valid email address"`), which Office and the PWA show under the field.

The rules are the same as Laravel's, through the
[somnambulist/validation](https://github.com/somnambulist-tech/validation) library. The module
adds two rules for ProcessWire:

- `page:template=customer`: the value is the ID of an existing page the user can see.
- `unique:customer,email`: no other customer has this email.

## Install

Modules → Refresh → install **Validation**. The library is included in the module's `vendor/`
folder, so there is nothing else to install on any server. To update it, run
`composer update --no-dev` in the module folder and commit the `vendor/` folder.

## Messages

Messages are in English in `messages/en.php` and are written to be shown under a form field
("Required", "Needs at least 3 characters"). An endpoint can replace a message for one field.

See `AGENTS.md` for all rules and conventions, and `API.md` for the PHP API.
