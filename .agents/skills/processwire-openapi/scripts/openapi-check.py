#!/usr/bin/env python3
"""
Structural checks for the merged OpenAPI spec from /api/openapi/.

Usage: openapi-check.py <spec.json | ->

Not a full OpenAPI schema validation; it catches the mistakes contributing modules
(Auth, JsonApi, ApiRouter, custom getOpenApi() methods) are likely to make:
dangling $refs, undeclared path parameters, missing security, unknown security schemes,
empty arrays where OpenAPI wants objects, broken discriminators. Exit code 1 on problems.
Standard library only.
"""
import json
import re
import sys

METHODS = {'get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'}


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__.strip())
        return 2
    spec = json.load(sys.stdin if sys.argv[1] == '-' else open(sys.argv[1], encoding='utf-8'))
    problems: list[str] = []
    warn: list[str] = []

    if not str(spec.get('openapi', '')).startswith('3.1'):
        problems.append(f"openapi version is {spec.get('openapi')!r}, expected 3.1.x")
    for key in ('title', 'version'):
        if not spec.get('info', {}).get(key):
            problems.append(f'info.{key} is missing')

    components = spec.get('components', {})
    schemas = components.get('schemas', {})
    schemes = components.get('securitySchemes', {})

    if 'security' in spec:
        warn.append('root "security" is set; operations should set their own via Auth::getOpenApiSecurity()')

    operation_count = 0
    for path, item in spec.get('paths', {}).items():
        if not path.startswith('/'):
            problems.append(f'{path}: path must start with /')
        wanted = set(re.findall(r'\{([^}]+)\}', path))
        for method, op in item.items():
            if method not in METHODS:
                problems.append(f'{path}: unknown method key {method!r}')
                continue
            operation_count += 1
            where = f'{method.upper()} {path}'
            declared = {p['name'] for p in op.get('parameters', []) if p.get('in') == 'path'}
            if wanted != declared:
                problems.append(f'{where}: path params {sorted(wanted)} but declared {sorted(declared)}')
            for p in op.get('parameters', []):
                if p.get('in') == 'path' and p.get('required') is not True:
                    problems.append(f'{where}: path parameter {p.get("name")} must be required')
            responses = op.get('responses')
            if not responses:
                problems.append(f'{where}: no responses')
            for code, response in (responses or {}).items():
                if 'description' not in response and '$ref' not in response:
                    problems.append(f'{where} {code}: response without description')
            if 'security' not in op:
                problems.append(f'{where}: no "security" (use Auth::getOpenApiSecurity())')
            for requirement in op.get('security', []):
                if not isinstance(requirement, dict):
                    problems.append(f'{where}: security entry {requirement!r} must be an object ({{}} for anonymous)')
                    continue
                for name in requirement:
                    if name not in schemes:
                        problems.append(f'{where}: unknown security scheme {name!r}')

    # $refs anywhere in the document
    text = json.dumps(spec)
    for ref in sorted(set(re.findall(r'"\$ref": "#/components/schemas/([^"]+)"', text))):
        if ref not in schemas:
            problems.append(f'dangling $ref #/components/schemas/{ref}')

    # PHP empty arrays where OpenAPI expects objects
    for name, schema in schemas.items():
        if schema == [] or schema.get('properties') == [] if isinstance(schema, dict) else False:
            problems.append(f'schema {name}: properties is [] (encode empty objects as {{}})')

    # Discriminators: mapping targets exist and carry the matching const
    for name, schema in schemas.items():
        disc = schema.get('discriminator') if isinstance(schema, dict) else None
        if not disc:
            continue
        prop = disc.get('propertyName')
        for value, target in disc.get('mapping', {}).items():
            target_name = target.rsplit('/', 1)[-1]
            target_schema = schemas.get(target_name)
            if target_schema is None:
                problems.append(f'{name}: discriminator maps {value!r} to missing {target_name}')
                continue
            consts = re.findall(r'"%s": \{[^{}]*"const": "([^"]*)"' % re.escape(prop), json.dumps(target_schema))
            if value not in consts:
                problems.append(f'{name}: {target_name}.{prop} should be const {value!r}')

    # Unused schemas are not an error, but often a sign of a typo
    used = set(re.findall(r'"#/components/schemas/([^"]+)"', text))
    unused = sorted(set(schemas) - used - {'Error', 'ValidationError'})
    if unused:
        warn.append('unused schemas: ' + ', '.join(unused))

    print(f"{spec.get('info', {}).get('title')}: {len(spec.get('paths', {}))} paths, "
          f'{operation_count} operations, {len(schemas)} schemas, {len(schemes)} security schemes')
    for w in warn:
        print('  warning:', w)
    for p in problems:
        print('  problem:', p)
    print('OK' if not problems else f'{len(problems)} problem(s)')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main())
