<?php

namespace ProcessWire;

/**
 * OpenAPI contribution of the JsonApi module
 *
 * Builds the JsonApi endpoints plus one schema per template, typed from its fields with
 * the same field kinds the API uses to read and write values. Used by JsonApi::getOpenApi(),
 * which the OpenApi module collects.
 *
 * Schema names:
 *   {Template}Page / {Template}Fields       per template (e.g. ArticlePage, ArticleFields)
 *   {Field}Item / {Field}ItemFields         repeater items
 *   {Field}Fieldset / {Field}FieldsetFields FieldsetPage values
 *   AnyPage                                 any page, discriminated by "template"
 *   FieldSchema / FieldSet / TemplateSchema field descriptors (FieldSet: { order, fields } keyed by name)
 *
 * @license MIT
 */
class JsonApiOpenApi extends Wire {

	protected JsonApi $api;

	/** Generated schemas, by name */
	protected array $schemas = [];

	/** Template names that get a typed page schema */
	protected array $templateNames = [];

	public function __construct(JsonApi $api) {
		parent::__construct();
		$this->api = $api;
	}

	public function build(): array {
		foreach ($this->wire()->templates as $template) {
			/** @var Template $template */
			if ($template->flags & Template::flagSystem) continue;
			$this->templateNames[] = $template->name;
		}

		$this->baseSchemas();
		foreach ($this->templateNames as $name) $this->templateSchema($this->wire()->templates->get($name));
		$this->anyPageSchema();

		return [
			'tags' => [
				['name' => 'Pages', 'description' => 'Read, create, update and delete pages'],
				['name' => 'Files', 'description' => 'Upload and delete files in file and image fields'],
				['name' => 'Schema', 'description' => 'Templates and fields, for building forms'],
			],
			'paths'      => $this->paths(),
			'components' => ['schemas' => $this->schemas],
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Paths
	// ─────────────────────────────────────────────────────────────────

	protected function paths(): array {
		$p        = $this->api->getPrefix();
		$ref      = fn(string $name) => ['$ref' => "#/components/schemas/$name"];
		$json     = fn(array $schema) => ['content' => ['application/json' => ['schema' => $schema]]];
		$response = fn(string $description, array $schema) => ['description' => $description] + $json($schema);
		$error    = fn(string $description) => $response($description, $ref('Error'));
		$errors   = fn(array $codes) => array_intersect_key([
			'400' => $error('Bad request'),
			'401' => $error('Not authenticated'),
			'403' => $error('Access denied or invalid CSRF token'),
			'404' => $error('Not found'),
			'409' => $error('Conflict'),
			'415' => $error('Content-Type must be application/json'),
			'422' => $response('Validation failed', $ref('ValidationError')),
		], array_flip($codes));
		$q        = fn(string $name, string $description, array $schema = ['type' => 'string']) => ['name' => $name, 'in' => 'query', 'required' => false, 'description' => $description, 'schema' => $schema];
		$path     = fn(string $name, string $description, array $schema = ['type' => 'integer']) => ['name' => $name, 'in' => 'path', 'required' => true, 'description' => $description, 'schema' => $schema];

		$translations = $q('translations', 'Multi-language fields (and file descriptions) as { language name: value } with the stored value of every language, the shape PATCH accepts. For editing translations. Page and reference title stay strings', ['type' => 'boolean']);
		$listParams = [
			$q('template', 'Template name, or several separated by |'),
			$q('parent', 'Direct parent: ID or path'),
			$q('ancestor', 'Any ancestor: ID or path'),
			$q('q', 'Title or name contains'),
			$q('status', 'published (default), unpublished or all. Unpublished pages are only listed for users who can edit them', ['type' => 'string', 'enum' => ['published', 'unpublished', 'all']]),
			$q('selector', 'Extra ProcessWire selector, e.g. "price<100". include, check_access, status and restricted fields are not allowed'),
			$q('sort', 'Comma-separated field names, - for descending, e.g. "-created,title"'),
			$q('limit', 'Page size, 1-200 (default 25)', ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]),
			$q('start', 'Offset', ['type' => 'integer', 'minimum' => 0]),
			$q('fields', 'Add field values to each item: comma-separated names, or *'),
			$q('depth', 'Levels of page references expanded with their fields (default 1)', ['type' => 'integer', 'minimum' => 0, 'maximum' => 3]),
			$translations,
		];
		$pageParams = [
			$q('fields', 'Only these fields: comma-separated names (default all)'),
			$q('depth', 'Levels of page references expanded with their fields (default 1)', ['type' => 'integer', 'minimum' => 0, 'maximum' => 3]),
			$q('schema', 'Add "schema": the template\'s field descriptors for this page and the current user ({ order, fields } keyed by field name, with viewable/editable). For building forms', ['type' => 'boolean']),
			$translations,
		];
		$idParam = $path('id', 'Page ID');
		$pageWithSchema = ['allOf' => [$ref('AnyPage'), ['type' => 'object', 'properties' => [
			'schema' => ['$ref' => '#/components/schemas/FieldSet', 'description' => 'Only with ?schema=1: field descriptors with viewable/editable for the current user on this page'],
		]]]];

		$paths = [
			$p => ['get' => [
				'tags' => ['Pages'], 'summary' => 'Endpoint index',
				'responses' => ['200' => $response('Endpoints of this API, the site\'s languages, the Auth endpoints and ApiRouter routes', ['type' => 'object', 'additionalProperties' => true, 'properties' => [
					'languages' => ['type' => 'array', 'description' => 'Values for ?lang. Empty without LanguageSupport', 'items' => ['type' => 'object', 'required' => ['name', 'title', 'default'], 'properties' => [
						'name' => ['type' => 'string'], 'title' => ['type' => 'string'], 'default' => ['type' => 'boolean'],
					]]],
				]])],
			]],
			"{$p}pages/" => [
				'get' => [
					'tags' => ['Pages'], 'summary' => 'List pages', 'parameters' => $listParams,
					'responses' => ['200' => $response('Pages', $ref('PageList'))] + $errors(['400', '401']),
				],
				'post' => [
					'tags' => ['Pages'], 'summary' => 'Create a page',
					'requestBody' => ['required' => true] + $json($ref('PageCreate')),
					'responses' => ['201' => $response('Created page', $ref('AnyPage'))] + $errors(['400', '401', '403', '404', '415', '422']),
				],
			],
			"{$p}pages/{id}/" => [
				'get' => [
					'tags' => ['Pages'], 'summary' => 'Get a page', 'parameters' => array_merge([$idParam], $pageParams),
					'responses' => ['200' => $response('Page with field values (plus "schema" with ?schema=1)', $pageWithSchema)] + $errors(['401', '403', '404']),
				],
				'patch' => [
					'tags' => ['Pages'], 'summary' => 'Update a page (partial)', 'parameters' => [$idParam],
					'description' => 'Only the given keys change. A page read from the API can be sent back as it is (read-only keys are ignored).',
					'requestBody' => ['required' => true] + $json($ref('PageUpdate')),
					'responses' => ['200' => $response('Updated page', $ref('AnyPage'))] + $errors(['400', '401', '403', '404', '415', '422']),
				],
				'put' => [
					'tags' => ['Pages'], 'summary' => 'Update a page (alias of PATCH)', 'parameters' => [$idParam],
					'requestBody' => ['required' => true] + $json($ref('PageUpdate')),
					'responses' => ['200' => $response('Updated page', $ref('AnyPage'))] + $errors(['400', '401', '403', '404', '415', '422']),
				],
				'delete' => [
					'tags' => ['Pages'], 'summary' => 'Trash or delete a page',
					'parameters' => [$idParam, $q('permanent', 'Delete instead of moving to the trash', ['type' => 'boolean'])],
					'responses' => ['200' => $response('Trashed or deleted', [
						'type' => 'object', 'properties' => ['success' => ['type' => 'boolean'], 'id' => ['type' => 'integer'], 'trashed' => ['type' => 'boolean'], 'deleted' => ['type' => 'boolean']],
					])] + $errors(['401', '403', '404', '409']),
				],
			],
			"{$p}pages/{path}/" => ['get' => [
				'tags' => ['Pages'], 'summary' => 'Get a page by path', 'description' => 'Non-numeric path segments, e.g. pages/about/team/',
				'parameters' => array_merge([$path('path', 'Page path without leading slash', ['type' => 'string'])], $pageParams),
				'responses' => ['200' => $response('Page with field values (plus "schema" with ?schema=1)', $pageWithSchema)] + $errors(['401', '403', '404']),
			]],
			"{$p}pages/{id}/children/" => ['get' => [
				'tags' => ['Pages'], 'summary' => 'List children of a page', 'parameters' => array_merge([$idParam], array_slice($listParams, 3)),
				'responses' => ['200' => $response('Child pages', $ref('PageList'))] + $errors(['400', '401', '403', '404']),
			]],
			"{$p}pages/{id}/files/{field}/" => ['post' => [
				'tags' => ['Files'], 'summary' => 'Upload files',
				'description' => 'Field rules apply (extensions, max files, max size). Images are scaled down to the field\'s max width/height. On single-file fields an upload replaces the existing file.',
				'parameters' => [$idParam, $path('field', 'File or image field name', ['type' => 'string'])],
				'requestBody' => ['required' => true, 'content' => ['multipart/form-data' => ['schema' => [
					'type' => 'object', 'properties' => [
						'file'        => ['type' => 'string', 'format' => 'binary', 'description' => 'One file'],
						'files[]'     => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary'], 'description' => 'Several files'],
						'description' => ['type' => 'string'],
					],
				]]]],
				'responses' => ['201' => $response('Uploaded', [
					'type' => 'object', 'properties' => [
						'success' => ['type' => 'boolean'], 'field' => ['type' => 'string'],
						'value' => ['description' => 'The field value after the upload'], 'warnings' => ['type' => 'array', 'items' => ['type' => 'string']],
					],
				])] + $errors(['400', '401', '403', '404']),
			]],
			"{$p}pages/{id}/files/{field}/{basename}/" => ['delete' => [
				'tags' => ['Files'], 'summary' => 'Delete a file',
				'parameters' => [$idParam, $path('field', 'File or image field name', ['type' => 'string']), $path('basename', 'File name', ['type' => 'string'])],
				'responses' => ['200' => $response('Deleted', ['type' => 'object', 'properties' => ['success' => ['type' => 'boolean'], 'field' => ['type' => 'string'], 'deleted' => ['type' => 'string']]])] + $errors(['401', '403', '404']),
			]],
			"{$p}templates/" => ['get' => [
				'tags' => ['Schema'], 'summary' => 'List templates (login required)',
				'responses' => ['200' => $response('Templates', ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'items' => ['type' => 'array', 'items' => $ref('TemplateSchema')]]])] + $errors(['401']),
			]],
			"{$p}templates/{name}/" => ['get' => [
				'tags' => ['Schema'], 'summary' => 'Template schema (login required)', 'parameters' => [$path('name', 'Template name', ['type' => 'string', 'enum' => $this->templateNames])],
				'responses' => ['200' => $response('Template with field descriptors', $ref('TemplateSchema'))] + $errors(['401', '404']),
			]],
			"{$p}fields/" => ['get' => [
				'tags' => ['Schema'], 'summary' => 'List fields (login required)',
				'responses' => ['200' => $response('Fields', ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'items' => ['type' => 'array', 'items' => $ref('FieldSchema')]]])] + $errors(['401']),
			]],
			"{$p}fields/{name}/" => ['get' => [
				'tags' => ['Schema'], 'summary' => 'Field schema (login required)', 'parameters' => [$path('name', 'Field name', ['type' => 'string'])],
				'responses' => ['200' => $response('Field descriptor', $ref('FieldSchema'))] + $errors(['401', '404']),
			]],
			"{$p}fields/{name}/options/" => ['get' => [
				'tags' => ['Schema'], 'summary' => 'Selectable values of a page reference or options field',
				'parameters' => [
					$path('name', 'Field name', ['type' => 'string']),
					$q('page', 'ID of the page being edited (page reference fields)', ['type' => 'integer']),
					$q('template', 'Template of a page being created (with parent, instead of page)'),
					$q('parent', 'Parent ID of a page being created (with template, instead of page)', ['type' => 'integer']),
					$q('q', 'Title or name contains'),
					$q('limit', 'Page size, 1-200', ['type' => 'integer']),
					$q('start', 'Offset', ['type' => 'integer']),
				],
				'responses' => ['200' => $response('Selectable pages (PageRef) or options (Option)', [
					'type' => 'object', 'properties' => [
						'total' => ['type' => 'integer'],
						'items' => ['type' => 'array', 'items' => ['oneOf' => [$ref('PageRef'), $ref('Option')]]],
					],
				])] + $errors(['400', '401', '403', '404']),
			]],
		];

		// Security of every operation comes from Auth's current settings for JsonApi
		/** @var Auth $auth */
		$auth = $this->wire()->modules->get('Auth');
		foreach ($paths as $url => $operations) {
			foreach ($operations as $method => $operation) {
				$paths[$url][$method]['security'] = $auth->getOpenApiSecurity('JsonApi', $method);
			}
		}
		return $paths;
	}

	// ─────────────────────────────────────────────────────────────────
	// Shared schemas
	// ─────────────────────────────────────────────────────────────────

	protected function baseSchemas(): void {
		$ref  = fn(string $name) => ['$ref' => "#/components/schemas/$name"];
		$date = ['type' => 'string', 'format' => 'date-time'];

		$this->schemas['PageRef'] = [
			'type' => 'object', 'description' => 'Compact reference to a page',
			'required' => ['id', 'name', 'title', 'path', 'template'],
			'properties' => [
				'id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'title' => ['type' => 'string'],
				'path' => ['type' => 'string'], 'template' => ['type' => 'string'],
			],
		];

		$this->schemas['PageMeta'] = [
			'type' => 'object', 'description' => 'Page properties, the current user\'s access, without field values',
			'required' => ['id', 'name', 'title', 'path', 'template', 'parentId', 'published', 'hidden', 'locked', 'created', 'modified', 'publishedAt', 'sort', 'numChildren', 'access'],
			'properties' => [
				'id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'title' => ['type' => 'string'],
				'path' => ['type' => 'string'], 'template' => ['type' => 'string'], 'parentId' => ['type' => 'integer'],
				'published' => ['type' => 'boolean'], 'hidden' => ['type' => 'boolean'], 'locked' => ['type' => 'boolean'],
				'created' => $date, 'modified' => $date, 'publishedAt' => ['type' => ['string', 'null'], 'format' => 'date-time'],
				'createdBy' => ['type' => ['object', 'null'], 'description' => 'Logged-in requests only', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']]],
				'modifiedBy' => ['type' => ['object', 'null'], 'description' => 'Logged-in requests only', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']]],
				'sort' => ['type' => 'integer'], 'numChildren' => ['type' => 'integer'],
				'access' => ['type' => 'object', 'required' => ['edit', 'publish', 'delete', 'move', 'addChildren'], 'properties' => [
					'edit' => ['type' => 'boolean'], 'publish' => ['type' => 'boolean'], 'delete' => ['type' => 'boolean'],
					'move' => ['type' => 'boolean'], 'addChildren' => ['type' => 'boolean'],
				]],
			],
		];

		$this->schemas['PageListItem'] = ['allOf' => [$ref('PageMeta'), [
			'type' => 'object',
			'properties' => ['fields' => ['type' => 'object', 'description' => 'Only with ?fields=', 'additionalProperties' => true]],
		]]];

		$this->schemas['PageList'] = [
			'type' => 'object', 'required' => ['total', 'start', 'limit', 'count', 'items'],
			'properties' => [
				'total' => ['type' => 'integer'], 'start' => ['type' => 'integer'], 'limit' => ['type' => 'integer'], 'count' => ['type' => 'integer'],
				'items' => ['type' => 'array', 'items' => $ref('PageListItem')],
			],
		];

		$this->schemas['File'] = [
			'type' => 'object', 'required' => ['url', 'basename', 'description', 'tags', 'ext', 'filesize', 'modified'],
			'properties' => [
				'url' => ['type' => 'string', 'format' => 'uri'], 'basename' => ['type' => 'string'], 'description' => ['oneOf' => [['type' => 'string'], ['type' => 'object', 'description' => 'With ?translations=1 (LanguageSupport): by language name', 'additionalProperties' => ['type' => 'string']]]],
				'tags' => ['type' => 'array', 'items' => ['type' => 'string']], 'ext' => ['type' => 'string'],
				'filesize' => ['type' => 'integer'], 'modified' => $date,
			],
		];

		$this->schemas['Image'] = ['allOf' => [$ref('File'), [
			'type' => 'object', 'required' => ['width', 'height', 'focus', 'variations'],
			'properties' => [
				'width' => ['type' => 'integer'], 'height' => ['type' => 'integer'],
				'focus' => ['type' => 'object', 'properties' => ['top' => ['type' => 'number'], 'left' => ['type' => 'number'], 'zoom' => ['type' => 'integer']]],
				'variations' => ['type' => 'object', 'description' => 'URLs by size name (JsonApi setting "Image sizes")', 'additionalProperties' => ['type' => ['string', 'null'], 'format' => 'uri']],
			],
		]]];

		$this->schemas['FileUpdate'] = [
			'type' => 'object', 'required' => ['basename'], 'description' => 'Existing file to keep, in order. Files left out are deleted',
			'properties' => [
				'basename' => ['type' => 'string'],
				'description' => ['oneOf' => [['type' => 'string'], ['type' => 'object', 'description' => 'By language name', 'additionalProperties' => ['type' => 'string']]]],
				'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
			],
		];

		$this->schemas['Option'] = [
			'type' => 'object', 'required' => ['id', 'value', 'title'],
			'properties' => ['id' => ['type' => 'integer'], 'value' => ['type' => 'string'], 'title' => ['type' => 'string']],
		];

		$this->schemas['Comment'] = [
			'type' => 'object',
			'properties' => [
				'id' => ['type' => 'integer'], 'parentId' => ['type' => ['integer', 'null']], 'cite' => ['type' => 'string'],
				'website' => ['type' => ['string', 'null']], 'text' => ['type' => 'string'], 'created' => $date,
				'stars' => ['type' => ['integer', 'null']], 'upvotes' => ['type' => 'integer'], 'downvotes' => ['type' => 'integer'],
			],
		];

		$writeCommon = [
			'name'      => ['type' => 'string', 'description' => 'Page name (URL segment). Generated from the title when omitted on create'],
			'parent'    => ['description' => 'Parent: ID, path or { id }', 'oneOf' => [['type' => 'integer'], ['type' => 'string'], ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]]],
			'published' => ['type' => 'boolean'],
			'hidden'    => ['type' => 'boolean'],
			'title'     => ['type' => 'string', 'description' => 'Shortcut for fields.title'],
			'fields'    => ['type' => 'object', 'description' => 'Field values in the same format they are read (see the {Template}Fields schemas)', 'additionalProperties' => true],
		];
		$this->schemas['PageCreate'] = [
			'type' => 'object', 'required' => ['template', 'parent'],
			'properties' => ['template' => ['type' => 'string', 'enum' => $this->templateNames]] + $writeCommon,
		];
		$this->schemas['PageUpdate'] = [
			'type' => 'object', 'description' => 'Only the given keys change. Read-only keys from a read response are ignored',
			'properties' => $writeCommon + [
				'template' => ['type' => 'string', 'description' => 'Change the template: needs page-template permission and a template allowed under the parent. Values of fields the new template lacks are deleted'],
				'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Place among the siblings (0 = first); with parent, among the new parent\'s children. Needs page-sort and manually sorted children'],
			],
		];

		$str = ['type' => 'string']; $nstr = ['type' => ['string', 'null']];
		$bool = ['type' => 'boolean']; $nint = ['type' => ['integer', 'null']]; $nnum = ['type' => ['number', 'null']];
		$this->schemas['FieldSchema'] = [
			'type' => 'object', 'required' => ['name', 'kind', 'label', 'type'], 'additionalProperties' => true,
			'description' => 'Field descriptor in the template\'s context. Common keys always; per-kind keys as listed; viewable/editable only in a page\'s ?schema=1',
			'properties' => [
				'name' => $str, 'kind' => ['type' => 'string', 'enum' => [
					'text', 'textarea', 'richtext', 'email', 'url', 'selector', 'integer', 'float', 'decimal', 'checkbox', 'toggle',
					'datetime', 'options', 'page', 'file', 'image', 'repeater', 'fieldsetPage', 'pageTable', 'comments', 'module',
					'fieldsetOpen', 'fieldsetClose', 'tabOpen', 'password', 'cache', 'other',
				]],
				'label' => $str, 'type' => ['type' => 'string', 'description' => 'Fieldtype class'],
				'description' => $str, 'notes' => $str,
				'required' => $bool, 'requiredIf' => $nstr, 'showIf' => ['type' => ['string', 'null'], 'description' => 'ProcessWire dependency selector, e.g. "type=company"'],
				'columnWidth' => ['type' => 'integer', 'description' => 'Width in percent (10-100)'],
				'collapsed' => ['type' => 'integer', 'description' => 'Raw Inputfield::collapsed* value'],
				'visibility' => ['type' => 'string', 'enum' => ['open', 'closed', 'hidden'], 'description' => 'The Visibility setting: hidden (never shown), closed (closed always or in some state), open'],
				'locked' => ['type' => 'boolean', 'description' => 'Visibility is a locked (display-only) option'],
				'readonly' => ['type' => 'boolean', 'description' => 'The kind is read-only in this API'],
				'multilanguage' => $bool, 'inputfield' => $str,
				'viewable' => ['type' => 'boolean', 'description' => 'Page ?schema=1 only: the current user may see this field on the page'],
				'editable' => ['type' => 'boolean', 'description' => 'Page ?schema=1 only: the current user may change it (page + field access, not locked, not read-only)'],
				// text kinds
				'maxlength' => $nint, 'minlength' => $nint, 'placeholder' => $nstr, 'pattern' => $nstr,
				// numbers
				'min' => $nnum, 'max' => $nnum, 'precision' => $nint,
				// page, options, files
				'multiple' => $bool,
				'parent' => $nstr, 'templates' => ['type' => 'array', 'items' => $str], 'allowAddNew' => $bool,
				'options' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'value' => $str, 'title' => $str]]],
				'maxFiles' => $nint, 'extensions' => ['type' => 'array', 'items' => $str], 'maxFilesize' => ['type' => ['integer', 'null'], 'description' => 'Bytes'],
				'maxWidth' => $nint, 'maxHeight' => $nint, 'minWidth' => $nint, 'minHeight' => $nint,
				// datetime
				'dateInputFormat' => $nstr, 'timeInputFormat' => $nstr,
				// repeater, fieldsetPage: sub-fields, same shape as FieldSet
				'minItems' => $nint, 'maxItems' => $nint, 'maxDepth' => $nint,
				'order' => ['type' => 'array', 'items' => $str, 'description' => 'Repeater/FieldsetPage sub-field names in order'],
				'fields' => ['type' => 'object', 'additionalProperties' => ['$ref' => '#/components/schemas/FieldSchema'], 'description' => 'Repeater/FieldsetPage sub-fields keyed by name'],
			],
		];
		$this->schemas['FieldSet'] = [
			'type' => 'object', 'required' => ['order', 'fields'],
			'description' => 'Field descriptors keyed by name, plus their order (template order, fieldset/tab open and _END markers included)',
			'properties' => [
				'order' => ['type' => 'array', 'items' => $str],
				'fields' => ['type' => 'object', 'additionalProperties' => ['$ref' => '#/components/schemas/FieldSchema']],
			],
		];
		$this->schemas['TemplateSchema'] = [
			'type' => 'object', 'required' => ['name', 'label'], 'additionalProperties' => true,
			'properties' => [
				'name' => $str, 'label' => $str,
				'noChildren' => $bool, 'noParents' => ['type' => 'integer'], 'definesAccess' => $bool, 'sortfield' => $nstr,
				'childTemplates' => ['type' => 'array', 'items' => $str],
				'parentTemplates' => ['type' => 'array', 'items' => $str],
				'order' => ['type' => 'array', 'items' => $str, 'description' => 'Field names in template order (single template only)'],
				'fields' => ['type' => 'object', 'additionalProperties' => ['$ref' => '#/components/schemas/FieldSchema'], 'description' => 'Field descriptors keyed by name (single template only)'],
			],
		];
	}

	protected function anyPageSchema(): void {
		$mapping = [];
		$oneOf   = [];
		foreach ($this->templateNames as $name) {
			$schema = $this->pascal($name, 'Page');
			$mapping[$name] = "#/components/schemas/$schema";
			$oneOf[] = ['$ref' => "#/components/schemas/$schema"];
		}
		$this->schemas['AnyPage'] = [
			'description'   => 'A page of any template; "template" tells which',
			'oneOf'         => $oneOf,
			'discriminator' => ['propertyName' => 'template', 'mapping' => $mapping],
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Per-template schemas
	// ─────────────────────────────────────────────────────────────────

	protected function templateSchema(Template $template): void {
		$pageName   = $this->pascal($template->name, 'Page');
		$fieldsName = $this->pascal($template->name, 'Fields');

		$this->schemas[$fieldsName] = $this->fieldsObject($template, "Field values of \"{$template->name}\" pages");
		$this->schemas[$pageName] = [
			'description' => $template->getLabel(),
			'allOf' => [
				['$ref' => '#/components/schemas/PageMeta'],
				[
					'type' => 'object', 'required' => ['template', 'parent', 'fields'],
					'properties' => [
						'template' => ['type' => 'string', 'const' => $template->name],
						'parent'   => ['oneOf' => [['$ref' => '#/components/schemas/PageRef'], ['type' => 'null']]],
						'fields'   => ['$ref' => "#/components/schemas/$fieldsName"],
					],
				],
			],
		];
	}

	/**
	 * Object schema of a template's field values
	 */
	protected function fieldsObject(Template $template, string $description): array {
		$properties = [];
		$required   = [];
		foreach ($template->fieldgroup as $field) {
			/** @var Field $field */
			$kind = $this->api->fieldKind($field);
			if (in_array($kind, JsonApi::noValueKinds, true)) continue;
			if (str_starts_with($field->name, 'repeater_')) continue;
			$ctx = $template->fieldgroup->getFieldContext($field) ?: $field;
			$properties[$field->name] = ['description' => $ctx->getLabel() ?: $field->name] + $this->fieldSchema($field, $kind);
			// Fields with access control can be left out for users who may not view them
			if (!$field->useRoles) $required[] = $field->name;
		}
		$schema = ['type' => 'object', 'description' => $description, 'properties' => (object) $properties];
		if ($required) $schema['required'] = $required;
		return $schema;
	}

	/**
	 * Schema of one field value, by kind
	 *
	 * Hookable: return the schema for a custom kind (see JsonApi::fieldKind()).
	 */
	public function ___fieldSchema(Field $field, string $kind): array {
		$ref      = fn(string $name) => ['$ref' => "#/components/schemas/$name"];
		$nullable = fn(array $schema) => ['oneOf' => [$schema, ['type' => 'null']]];
		$multiple = $this->isMultiple($field, $kind);
		$listOr   = fn(array $item) => $multiple ? ['type' => 'array', 'items' => $item] : $nullable($item);
		// Multi-language: a string in the ?lang language, or { language name: value } with ?translations=1
		$lang     = fn(array $schema) => $field->type instanceof FieldtypeLanguageInterface
			? ['oneOf' => [$schema, ['type' => 'object', 'description' => 'With ?translations=1: stored value by language name', 'additionalProperties' => $schema]]]
			: $schema;

		switch ($kind) {
			case 'text':
			case 'textarea':
				return $lang(['type' => 'string']);
			case 'email':
				return ['type' => 'string', 'format' => 'email'];
			case 'url':
				return ['type' => 'string', 'format' => 'uri-reference'];
			case 'selector':
				return ['type' => 'string', 'description' => 'ProcessWire selector'];
			case 'richtext':
				return $lang(['type' => 'string', 'contentMediaType' => 'text/html']);
			case 'integer':
				return array_filter([
					'type' => ['integer', 'null'],
					'minimum' => $this->number($field->get('min')),
					'maximum' => $this->number($field->get('max')),
				], fn($v) => $v !== null);
			case 'float':
				return ['type' => ['number', 'null']];
			case 'decimal':
				return ['type' => ['string', 'null'], 'description' => 'Decimal number as a string (keeps precision)'];
			case 'checkbox':
				return ['type' => 'boolean'];
			case 'toggle':
				return ['enum' => [true, false, 'other', null]];
			case 'datetime':
				return ['type' => ['string', 'null'], 'format' => 'date-time'];
			case 'options':
				return $listOr($ref('Option'));
			case 'file':
				return $listOr($ref('File'));
			case 'image':
				return $listOr($ref('Image'));
			case 'page':
				return $listOr($this->pageTarget($field));
			case 'pageTable':
				return ['type' => 'array', 'items' => $ref('AnyPage')];
			case 'repeater':
				return ['type' => 'array', 'items' => $ref($this->repeaterSchema($field, 'Item'))];
			case 'fieldsetPage':
				return $nullable($ref($this->repeaterSchema($field, 'Fieldset')));
			case 'comments':
				return ['type' => 'array', 'items' => $ref('Comment')];
			case 'module':
				return ['type' => ['string', 'null'], 'description' => 'Module class name'];
		}
		return ['description' => 'Value of an unsupported fieldtype (read-only, generic conversion)'];
	}

	/**
	 * Referenced page: the typed page schemas of the allowed templates, or a compact reference
	 * (beyond ?depth= or in a cycle)
	 */
	protected function pageTarget(Field $field): array {
		$ids = array_merge((array) $field->get('template_ids'), (int) $field->get('template_id') ? [(int) $field->get('template_id')] : []);
		$targets = [];
		foreach ($ids as $id) {
			$template = $this->wire()->templates->get((int) $id);
			if ($template && in_array($template->name, $this->templateNames, true)) {
				$targets[] = ['$ref' => '#/components/schemas/' . $this->pascal($template->name, 'Page')];
			}
		}
		if (!$targets) $targets[] = ['$ref' => '#/components/schemas/AnyPage'];
		$targets[] = ['$ref' => '#/components/schemas/PageRef'];
		return ['oneOf' => $targets];
	}

	/**
	 * Schema for repeater items ("Item") or FieldsetPage values ("Fieldset"); returns its name
	 */
	protected function repeaterSchema(Field $field, string $suffix): string {
		$name       = $this->pascal($field->name, $suffix);
		$fieldsName = $this->pascal($field->name, $suffix . 'Fields');
		if (isset($this->schemas[$name])) return $name;

		$this->schemas[$name] = []; // reserve first, so nested repeaters can't recurse forever
		$template = $field->type->getRepeaterTemplate($field);
		$this->schemas[$fieldsName] = $template
			? $this->fieldsObject($template, "Fields of \"{$field->name}\" " . ($suffix === 'Item' ? 'items' : 'values'))
			: ['type' => 'object'];

		$properties = ['id' => ['type' => 'integer']];
		if ($suffix === 'Item' && (int) $field->get('repeaterDepth') > 0) {
			$properties['depth'] = ['type' => 'integer', 'minimum' => 0, 'maximum' => (int) $field->get('repeaterDepth')];
		}
		$properties['fields'] = ['$ref' => "#/components/schemas/$fieldsName"];

		$this->schemas[$name] = [
			'type' => 'object', 'required' => ['id', 'fields'], 'properties' => $properties,
			'description' => $suffix === 'Item'
				? "Item of \"{$field->name}\". To write, send the full list: { id, fields } updates, { fields } adds, left out removes"
				: "Value of \"{$field->name}\". To write, send { fields: { … } } (partial)",
		];
		return $name;
	}

	// ─────────────────────────────────────────────────────────────────
	// Helpers
	// ─────────────────────────────────────────────────────────────────

	protected function isMultiple(Field $field, string $kind): bool {
		switch ($kind) {
			case 'page':
				return (int) $field->get('derefAsPage') === FieldtypePage::derefAsPageArray;
			case 'options':
				$class = (string) ($field->get('inputfieldClass') ?: 'InputfieldSelect');
				return in_array('InputfieldHasArrayValue', wireClassImplements($class), true);
			case 'file':
			case 'image':
				$format = (int) $field->get('outputFormat');
				if ($format === FieldtypeFile::outputFormatArray) return true;
				if ($format === FieldtypeFile::outputFormatSingle) return false;
				return (int) $field->get('maxFiles') !== 1;
		}
		return false;
	}

	protected function number(mixed $value): int|float|null {
		return $value === null || $value === '' || !is_numeric($value) ? null : $value + 0;
	}

	/**
	 * "basic-page" + "Page" → "BasicPage" (no doubled suffix), "seo_meta" + "Fields" → "SeoMetaFields"
	 */
	protected function pascal(string $name, string $suffix): string {
		$base = implode('', array_map('ucfirst', preg_split('/[^a-z0-9]+/i', $name, -1, PREG_SPLIT_NO_EMPTY)));
		if (ctype_digit($base[0] ?? 'x')) $base = "T$base";
		return str_ends_with($base, $suffix) ? $base : $base . $suffix;
	}
}
