<?php
// Created from openapi.yaml with "composer openapi", do not edit. The JSON has the same content, because PHP cannot read YAML.
return ['yaml' => <<<'YAML'
openapi: 3.1.0
info:
  title: Pass the List
  version: 0.1.0-alpha.6
  summary: Turn shopping lists and recipes into links for the Bring! shopping app
  description: |
    Send a list or a recipe and get back two links: its public page and one that opens it in Bring!.

    These pages are public, because the Bring! server has to read them. A list expires after the chosen time. A recipe
    stays until you delete it, and its page works as long as you share it. The API requires a token, which you create
    on the admin page.

    Any request to the API can also be answered with 405 (method not allowed, see the `Allow` header) or
    500 (internal error), both as defined in RFC 9457. From version 1.0.0 on, only new optional fields
    and new values for `language` are added within a major version. Ignore response fields that you do not know. The recognised
    units and the wording of merged entries and error messages may change, so rely on the status and on
    `errors[].pointer`.
  license:
    name: MIT
    identifier: MIT
servers:
  - url: https://{host}/{folder}
    variables:
      host:
        default: example.org
      folder:
        default: pass-the-list
security:
  - token: []
tags:
  - name: Lists
    description: Create, view and delete shopping lists, which expire
  - name: Recipes
    description: Create, view and delete recipes, which stay
paths:
  /api/lists.php:
    get:
      tags: [Lists]
      operationId: getLists
      summary: Show all lists that have not expired, newest first
      responses:
        '200':
          description: All current lists
          content:
            application/json:
              schema:
                type: object
                required: [lists]
                properties:
                  lists:
                    type: array
                    items:
                      $ref: '#/components/schemas/List'
        '401': { $ref: '#/components/responses/Unauthorized' }
        '403': { $ref: '#/components/responses/HttpsRequired' }
    post:
      tags: [Lists]
      operationId: createList
      summary: Create a list
      description: |
        Items with the same name are merged into one entry, ignoring upper and lower case.
        Equal units are added up, other units are appended as a note. Common English and German units are recognised in
        singular and plural: 1 can and 1 can become "2 cans". Units are not converted:
        1 kg and 500 g become "1 kg Flour (+ 500 g)".
      requestBody:
        required: true
        description: At most 256 KiB.
        content:
          application/json:
            schema:
              $ref: '#/components/schemas/NewList'
            examples:
              groceries:
                summary: List with amounts, units and notes
                value:
                  title: Groceries
                  expiresInHours: 48
                  language: en
                  items:
                    - { name: Carrots, amount: 500, unit: g }
                    - { name: Eggs, amount: 6 }
                    - { name: Parsley, note: fresh }
              minimal:
                summary: Required fields only
                value:
                  title: Shopping
                  items:
                    - name: Milk
      responses:
        '201':
          description: List has been created
          headers:
            Location:
              description: Address of the public page
              schema: { type: string, format: uri }
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/List'
              example:
                id: 3f2a9c0e7b1d4856a0c3e5f718293a4b
                title: Groceries
                language: en
                url: https://example.org/pass-the-list/lists/?id=3f2a9c0e7b1d4856a0c3e5f718293a4b
                bringUrl: https://api.getbring.com/rest/bringrecipes/deeplink?url=https%3A%2F%2Fexample.org%2Fpass-the-list%2Flists%2F%3Fid%3D3f2a9c0e7b1d4856a0c3e5f718293a4b&source=web&baseQuantity=1&requestedQuantity=1
                createdAt: '2027-01-04T18:00:00Z'
                expiresAt: '2027-01-05T18:00:00Z'
        '400': { $ref: '#/components/responses/Problem' }
        '401': { $ref: '#/components/responses/Unauthorized' }
        '403': { $ref: '#/components/responses/HttpsRequired' }
        '413': { $ref: '#/components/responses/Problem' }
        '415': { $ref: '#/components/responses/Problem' }
        '422':
          description: The input does not match the schema
          content:
            application/problem+json:
              schema:
                $ref: '#/components/schemas/Problem'
              example:
                title: Invalid input
                status: 422
                errors:
                  - pointer: /items/0/amount
                    message: Must be a number from 0.001 to 1000000
        '500': { $ref: '#/components/responses/Problem' }
    delete:
      tags: [Lists]
      operationId: deleteList
      summary: Delete a list before it expires
      parameters:
        - $ref: '#/components/parameters/Id'
      responses:
        '204':
          description: List has been deleted
        '401': { $ref: '#/components/responses/Unauthorized' }
        '403': { $ref: '#/components/responses/HttpsRequired' }
        '404': { $ref: '#/components/responses/Problem' }
  /lists/:
    get:
      tags: [Lists]
      operationId: showList
      summary: Public page of a list
      description: |
        HTML page with a schema.org recipe as JSON-LD. This is the page Bring! reads.
        The texts around the list are in the language of the list. If there is no list, the page follows
        `Accept-Language`.
      security: []
      parameters:
        - $ref: '#/components/parameters/Id'
      responses:
        '200':
          description: Page of the list
          content:
            text/html:
              schema: { type: string }
        '404':
          description: Unknown or expired
          content:
            text/html:
              schema: { type: string }
  /api/recipes.php:
    get:
      tags: [Recipes]
      operationId: getRecipes
      summary: Show all recipes, newest first
      responses:
        '200':
          description: All recipes, also those that are not shared
          content:
            application/json:
              schema:
                type: object
                required: [recipes]
                properties:
                  recipes:
                    type: array
                    items:
                      $ref: '#/components/schemas/Recipe'
        '401': { $ref: '#/components/responses/Unauthorized' }
        '403': { $ref: '#/components/responses/HttpsRequired' }
    post:
      tags: [Recipes]
      operationId: createRecipe
      summary: Create a recipe
      description: |
        The ingredients stay as they are, also if one appears twice. Bring! reads name, picture, servings and
        ingredients, but not the steps.
      requestBody:
        required: true
        description: At most 3 MiB.
        content:
          application/json:
            schema:
              $ref: '#/components/schemas/NewRecipe'
            examples:
              soup:
                summary: Recipe with steps
                value:
                  title: Carrot soup
                  servings: 4
                  minutes: 35
                  language: en
                  items:
                    - { name: Carrots, amount: 500, unit: g }
                    - { name: Vegetable stock, amount: 1, unit: l }
                    - { name: Ginger, note: a small piece }
                  steps:
                    - Peel and slice the carrots and the ginger.
                    - Cook them in the stock for 20 minutes, then blend.
              private:
                summary: Not shared
                value:
                  title: Pancakes
                  servings: 2
                  shared: false
                  items:
                    - { name: Eggs, amount: 3 }
      responses:
        '201':
          description: Recipe has been created
          headers:
            Location:
              description: Address of the public page, missing if the recipe is not shared
              schema: { type: string, format: uri }
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/Recipe'
              example:
                id: 7c1e4b9a2d5f4038b6a1c9e0d7f25834
                title: Carrot soup
                language: en
                servings: 4
                minutes: 35
                shared: true
                url: https://example.org/pass-the-list/recipes/?id=7c1e4b9a2d5f4038b6a1c9e0d7f25834
                bringUrl: https://api.getbring.com/rest/bringrecipes/deeplink?url=https%3A%2F%2Fexample.org%2Fpass-the-list%2Frecipes%2F%3Fid%3D7c1e4b9a2d5f4038b6a1c9e0d7f25834&source=web&baseQuantity=4&requestedQuantity=4
                createdAt: '2027-01-04T18:00:00Z'
        '400': { $ref: '#/components/responses/Problem' }
        '401': { $ref: '#/components/responses/Unauthorized' }
        '403': { $ref: '#/components/responses/HttpsRequired' }
        '413': { $ref: '#/components/responses/Problem' }
        '415': { $ref: '#/components/responses/Problem' }
        '422':
          description: The input does not match the schema
          content:
            application/problem+json:
              schema:
                $ref: '#/components/schemas/Problem'
              example:
                title: Invalid input
                status: 422
                errors:
                  - pointer: /servings
                    message: Must be an integer from 1 to 100
        '500': { $ref: '#/components/responses/Problem' }
    delete:
      tags: [Recipes]
      operationId: deleteRecipe
      summary: Delete a recipe and its picture
      parameters:
        - $ref: '#/components/parameters/Id'
      responses:
        '204':
          description: Recipe has been deleted
        '401': { $ref: '#/components/responses/Unauthorized' }
        '403': { $ref: '#/components/responses/HttpsRequired' }
        '404': { $ref: '#/components/responses/Problem' }
  /recipes/:
    get:
      tags: [Recipes]
      operationId: showRecipe
      summary: Public page of a recipe
      description: |
        HTML page with a schema.org recipe as JSON-LD. This is the page Bring! reads.
        If the recipe is not available, the page follows `Accept-Language`.
      security: []
      parameters:
        - $ref: '#/components/parameters/Id'
        - name: servings
          in: query
          description: Shows the amounts for this number of servings. Without it, the page shows the recipe as it is stored.
          schema: { type: integer, minimum: 1, maximum: 100 }
      responses:
        '200':
          description: Page of the recipe
          content:
            text/html:
              schema: { type: string }
        '404':
          description: Unknown or not shared
          content:
            text/html:
              schema: { type: string }
components:
  securitySchemes:
    token:
      type: http
      scheme: bearer
      description: Create it on the admin page. It may have an expiry date.
  parameters:
    Id:
      name: id
      in: query
      required: true
      schema: { type: string, pattern: '^[a-f0-9]{32}$' }
  responses:
    Problem:
      description: Error as defined in RFC 9457
      content:
        application/problem+json:
          schema:
            $ref: '#/components/schemas/Problem'
    HttpsRequired:
      description: The request was not sent over HTTPS
      content:
        application/problem+json:
          schema:
            $ref: '#/components/schemas/Problem'
    Unauthorized:
      description: The token is missing, wrong or expired
      headers:
        WWW-Authenticate:
          schema: { type: string }
      content:
        application/problem+json:
          schema:
            $ref: '#/components/schemas/Problem'
  schemas:
    NewList:
      type: object
      additionalProperties: false
      required: [title, items]
      properties:
        title:
          type: string
          minLength: 1
          maxLength: 120
          description: Name of the list, used as the recipe name for the import.
        items:
          type: array
          minItems: 1
          maxItems: 200
          items:
            $ref: '#/components/schemas/Item'
        expiresInHours:
          type: integer
          minimum: 1
          maximum: 720
          default: 24
          description: The list is no longer available after this many hours.
        language:
          $ref: '#/components/schemas/Language'
    NewRecipe:
      type: object
      additionalProperties: false
      required: [title, items]
      properties:
        title:
          type: string
          minLength: 1
          maxLength: 120
          description: Name of the recipe.
        servings:
          type: integer
          minimum: 1
          maximum: 100
          default: 4
          description: How many servings the amounts are for. Best always send it.
        minutes:
          type: integer
          minimum: 1
          maximum: 2880
          description: How long it takes. Leave it out if you do not know.
        items:
          type: array
          minItems: 1
          maxItems: 200
          description: The ingredients.
          items:
            $ref: '#/components/schemas/Item'
        steps:
          type: array
          maxItems: 50
          description: How to prepare it, one text per step and without numbers.
          items: { type: string, minLength: 1, maxLength: 1000 }
        image:
          type: string
          contentEncoding: base64
          contentMediaType: image/jpeg
          description: |
            Picture of the dish, a JPEG file with at most 2 MiB and 4096 pixels per side. Data such as the place where a
            photo was taken is removed, but also its orientation, so rotate the picture before you send it.
        shared:
          type: boolean
          default: true
          description: Whether everybody with the link can see the recipe. You can change it on the admin page.
        language:
          $ref: '#/components/schemas/Language'
    Language:
      type: string
      enum: [en, de]
      default: en
      description: |
        Language of the public page, the same for everybody. It also decides the plural of units that exist in
        several languages, such as Tube. Best always send it.
    Item:
      type: object
      additionalProperties: false
      required: [name]
      dependentRequired:
        unit: [amount]
      properties:
        name:
          type: string
          minLength: 1
          maxLength: 100
          description: The item only, without an amount. Bring! uses it to pick icon and section.
          examples: [Carrots]
        amount:
          type: number
          minimum: 0.001
          maximum: 1000000
          description: Amount to buy, rounded to three decimal places. Leave it out if it does not matter.
          examples: [500]
        unit:
          type: string
          minLength: 1
          maxLength: 20
          description: Free text such as g, ml or tbsp. Leave it out for things you count.
          examples: [g]
        note:
          type: string
          minLength: 1
          maxLength: 200
          description: Extra information, shown next to the amount in Bring!.
          examples: [fresh]
    List:
      type: object
      required: [id, title, language, url, bringUrl, createdAt, expiresAt]
      properties:
        id: { type: string, pattern: '^[a-f0-9]{32}$' }
        title: { type: string }
        language:
          $ref: '#/components/schemas/Language'
        url:
          type: string
          format: uri
          description: Public page of the list. Share this link, for example with friends.
        bringUrl:
          type: string
          format: uri
          description: Opens the list in Bring!. Open this link on your phone.
        createdAt: { type: string, format: date-time }
        expiresAt: { type: string, format: date-time }
    Recipe:
      type: object
      required: [id, title, language, servings, minutes, shared, url, bringUrl, createdAt]
      properties:
        id: { type: string, pattern: '^[a-f0-9]{32}$' }
        title: { type: string }
        language:
          $ref: '#/components/schemas/Language'
        servings: { type: integer }
        minutes: { type: [integer, 'null'] }
        shared: { type: boolean }
        url:
          type: [string, 'null']
          format: uri
          description: Public page of the recipe, null if it is not shared.
        bringUrl:
          type: [string, 'null']
          format: uri
          description: Opens the recipe in Bring!, null if it is not shared.
        createdAt: { type: string, format: date-time }
    Problem:
      type: object
      required: [title, status]
      properties:
        title: { type: string }
        status: { type: integer }
        detail: { type: string }
        errors:
          type: array
          items:
            type: object
            required: [pointer, message]
            properties:
              pointer:
                type: string
                description: JSON Pointer to the invalid field
              message: { type: string }

YAML, 'json' => <<<'JSON'
{"openapi":"3.1.0","info":{"title":"Pass the List","version":"0.1.0-alpha.6","summary":"Turn shopping lists and recipes into links for the Bring! shopping app","description":"Send a list or a recipe and get back two links: its public page and one that opens it in Bring!.\n\nThese pages are public, because the Bring! server has to read them. A list expires after the chosen time. A recipe\nstays until you delete it, and its page works as long as you share it. The API requires a token, which you create\non the admin page.\n\nAny request to the API can also be answered with 405 (method not allowed, see the `Allow` header) or\n500 (internal error), both as defined in RFC 9457. From version 1.0.0 on, only new optional fields\nand new values for `language` are added within a major version. Ignore response fields that you do not know. The recognised\nunits and the wording of merged entries and error messages may change, so rely on the status and on\n`errors[].pointer`.\n","license":{"name":"MIT","identifier":"MIT"}},"servers":[{"url":"https://{host}/{folder}","variables":{"host":{"default":"example.org"},"folder":{"default":"pass-the-list"}}}],"security":[{"token":[]}],"tags":[{"name":"Lists","description":"Create, view and delete shopping lists, which expire"},{"name":"Recipes","description":"Create, view and delete recipes, which stay"}],"paths":{"/api/lists.php":{"get":{"tags":["Lists"],"operationId":"getLists","summary":"Show all lists that have not expired, newest first","responses":{"200":{"description":"All current lists","content":{"application/json":{"schema":{"type":"object","required":["lists"],"properties":{"lists":{"type":"array","items":{"$ref":"#/components/schemas/List"}}}}}}},"401":{"$ref":"#/components/responses/Unauthorized"},"403":{"$ref":"#/components/responses/HttpsRequired"}}},"post":{"tags":["Lists"],"operationId":"createList","summary":"Create a list","description":"Items with the same name are merged into one entry, ignoring upper and lower case.\nEqual units are added up, other units are appended as a note. Common English and German units are recognised in\nsingular and plural: 1 can and 1 can become \"2 cans\". Units are not converted:\n1 kg and 500 g become \"1 kg Flour (+ 500 g)\".\n","requestBody":{"required":true,"description":"At most 256 KiB.","content":{"application/json":{"schema":{"$ref":"#/components/schemas/NewList"},"examples":{"groceries":{"summary":"List with amounts, units and notes","value":{"title":"Groceries","expiresInHours":48,"language":"en","items":[{"name":"Carrots","amount":500,"unit":"g"},{"name":"Eggs","amount":6},{"name":"Parsley","note":"fresh"}]}},"minimal":{"summary":"Required fields only","value":{"title":"Shopping","items":[{"name":"Milk"}]}}}}}},"responses":{"201":{"description":"List has been created","headers":{"Location":{"description":"Address of the public page","schema":{"type":"string","format":"uri"}}},"content":{"application/json":{"schema":{"$ref":"#/components/schemas/List"},"example":{"id":"3f2a9c0e7b1d4856a0c3e5f718293a4b","title":"Groceries","language":"en","url":"https://example.org/pass-the-list/lists/?id=3f2a9c0e7b1d4856a0c3e5f718293a4b","bringUrl":"https://api.getbring.com/rest/bringrecipes/deeplink?url=https%3A%2F%2Fexample.org%2Fpass-the-list%2Flists%2F%3Fid%3D3f2a9c0e7b1d4856a0c3e5f718293a4b&source=web&baseQuantity=1&requestedQuantity=1","createdAt":"2027-01-04T18:00:00Z","expiresAt":"2027-01-05T18:00:00Z"}}}},"400":{"$ref":"#/components/responses/Problem"},"401":{"$ref":"#/components/responses/Unauthorized"},"403":{"$ref":"#/components/responses/HttpsRequired"},"413":{"$ref":"#/components/responses/Problem"},"415":{"$ref":"#/components/responses/Problem"},"422":{"description":"The input does not match the schema","content":{"application/problem+json":{"schema":{"$ref":"#/components/schemas/Problem"},"example":{"title":"Invalid input","status":422,"errors":[{"pointer":"/items/0/amount","message":"Must be a number from 0.001 to 1000000"}]}}}},"500":{"$ref":"#/components/responses/Problem"}}},"delete":{"tags":["Lists"],"operationId":"deleteList","summary":"Delete a list before it expires","parameters":[{"$ref":"#/components/parameters/Id"}],"responses":{"204":{"description":"List has been deleted"},"401":{"$ref":"#/components/responses/Unauthorized"},"403":{"$ref":"#/components/responses/HttpsRequired"},"404":{"$ref":"#/components/responses/Problem"}}}},"/lists/":{"get":{"tags":["Lists"],"operationId":"showList","summary":"Public page of a list","description":"HTML page with a schema.org recipe as JSON-LD. This is the page Bring! reads.\nThe texts around the list are in the language of the list. If there is no list, the page follows\n`Accept-Language`.\n","security":[],"parameters":[{"$ref":"#/components/parameters/Id"}],"responses":{"200":{"description":"Page of the list","content":{"text/html":{"schema":{"type":"string"}}}},"404":{"description":"Unknown or expired","content":{"text/html":{"schema":{"type":"string"}}}}}}},"/api/recipes.php":{"get":{"tags":["Recipes"],"operationId":"getRecipes","summary":"Show all recipes, newest first","responses":{"200":{"description":"All recipes, also those that are not shared","content":{"application/json":{"schema":{"type":"object","required":["recipes"],"properties":{"recipes":{"type":"array","items":{"$ref":"#/components/schemas/Recipe"}}}}}}},"401":{"$ref":"#/components/responses/Unauthorized"},"403":{"$ref":"#/components/responses/HttpsRequired"}}},"post":{"tags":["Recipes"],"operationId":"createRecipe","summary":"Create a recipe","description":"The ingredients stay as they are, also if one appears twice. Bring! reads name, picture, servings and\ningredients, but not the steps.\n","requestBody":{"required":true,"description":"At most 3 MiB.","content":{"application/json":{"schema":{"$ref":"#/components/schemas/NewRecipe"},"examples":{"soup":{"summary":"Recipe with steps","value":{"title":"Carrot soup","servings":4,"minutes":35,"language":"en","items":[{"name":"Carrots","amount":500,"unit":"g"},{"name":"Vegetable stock","amount":1,"unit":"l"},{"name":"Ginger","note":"a small piece"}],"steps":["Peel and slice the carrots and the ginger.","Cook them in the stock for 20 minutes, then blend."]}},"private":{"summary":"Not shared","value":{"title":"Pancakes","servings":2,"shared":false,"items":[{"name":"Eggs","amount":3}]}}}}}},"responses":{"201":{"description":"Recipe has been created","headers":{"Location":{"description":"Address of the public page, missing if the recipe is not shared","schema":{"type":"string","format":"uri"}}},"content":{"application/json":{"schema":{"$ref":"#/components/schemas/Recipe"},"example":{"id":"7c1e4b9a2d5f4038b6a1c9e0d7f25834","title":"Carrot soup","language":"en","servings":4,"minutes":35,"shared":true,"url":"https://example.org/pass-the-list/recipes/?id=7c1e4b9a2d5f4038b6a1c9e0d7f25834","bringUrl":"https://api.getbring.com/rest/bringrecipes/deeplink?url=https%3A%2F%2Fexample.org%2Fpass-the-list%2Frecipes%2F%3Fid%3D7c1e4b9a2d5f4038b6a1c9e0d7f25834&source=web&baseQuantity=4&requestedQuantity=4","createdAt":"2027-01-04T18:00:00Z"}}}},"400":{"$ref":"#/components/responses/Problem"},"401":{"$ref":"#/components/responses/Unauthorized"},"403":{"$ref":"#/components/responses/HttpsRequired"},"413":{"$ref":"#/components/responses/Problem"},"415":{"$ref":"#/components/responses/Problem"},"422":{"description":"The input does not match the schema","content":{"application/problem+json":{"schema":{"$ref":"#/components/schemas/Problem"},"example":{"title":"Invalid input","status":422,"errors":[{"pointer":"/servings","message":"Must be an integer from 1 to 100"}]}}}},"500":{"$ref":"#/components/responses/Problem"}}},"delete":{"tags":["Recipes"],"operationId":"deleteRecipe","summary":"Delete a recipe and its picture","parameters":[{"$ref":"#/components/parameters/Id"}],"responses":{"204":{"description":"Recipe has been deleted"},"401":{"$ref":"#/components/responses/Unauthorized"},"403":{"$ref":"#/components/responses/HttpsRequired"},"404":{"$ref":"#/components/responses/Problem"}}}},"/recipes/":{"get":{"tags":["Recipes"],"operationId":"showRecipe","summary":"Public page of a recipe","description":"HTML page with a schema.org recipe as JSON-LD. This is the page Bring! reads.\nIf the recipe is not available, the page follows `Accept-Language`.\n","security":[],"parameters":[{"$ref":"#/components/parameters/Id"},{"name":"servings","in":"query","description":"Shows the amounts for this number of servings. Without it, the page shows the recipe as it is stored.","schema":{"type":"integer","minimum":1,"maximum":100}}],"responses":{"200":{"description":"Page of the recipe","content":{"text/html":{"schema":{"type":"string"}}}},"404":{"description":"Unknown or not shared","content":{"text/html":{"schema":{"type":"string"}}}}}}}},"components":{"securitySchemes":{"token":{"type":"http","scheme":"bearer","description":"Create it on the admin page. It may have an expiry date."}},"parameters":{"Id":{"name":"id","in":"query","required":true,"schema":{"type":"string","pattern":"^[a-f0-9]{32}$"}}},"responses":{"Problem":{"description":"Error as defined in RFC 9457","content":{"application/problem+json":{"schema":{"$ref":"#/components/schemas/Problem"}}}},"HttpsRequired":{"description":"The request was not sent over HTTPS","content":{"application/problem+json":{"schema":{"$ref":"#/components/schemas/Problem"}}}},"Unauthorized":{"description":"The token is missing, wrong or expired","headers":{"WWW-Authenticate":{"schema":{"type":"string"}}},"content":{"application/problem+json":{"schema":{"$ref":"#/components/schemas/Problem"}}}}},"schemas":{"NewList":{"type":"object","additionalProperties":false,"required":["title","items"],"properties":{"title":{"type":"string","minLength":1,"maxLength":120,"description":"Name of the list, used as the recipe name for the import."},"items":{"type":"array","minItems":1,"maxItems":200,"items":{"$ref":"#/components/schemas/Item"}},"expiresInHours":{"type":"integer","minimum":1,"maximum":720,"default":24,"description":"The list is no longer available after this many hours."},"language":{"$ref":"#/components/schemas/Language"}}},"NewRecipe":{"type":"object","additionalProperties":false,"required":["title","items"],"properties":{"title":{"type":"string","minLength":1,"maxLength":120,"description":"Name of the recipe."},"servings":{"type":"integer","minimum":1,"maximum":100,"default":4,"description":"How many servings the amounts are for. Best always send it."},"minutes":{"type":"integer","minimum":1,"maximum":2880,"description":"How long it takes. Leave it out if you do not know."},"items":{"type":"array","minItems":1,"maxItems":200,"description":"The ingredients.","items":{"$ref":"#/components/schemas/Item"}},"steps":{"type":"array","maxItems":50,"description":"How to prepare it, one text per step and without numbers.","items":{"type":"string","minLength":1,"maxLength":1000}},"image":{"type":"string","contentEncoding":"base64","contentMediaType":"image/jpeg","description":"Picture of the dish, a JPEG file with at most 2 MiB and 4096 pixels per side. Data such as the place where a\nphoto was taken is removed, but also its orientation, so rotate the picture before you send it.\n"},"shared":{"type":"boolean","default":true,"description":"Whether everybody with the link can see the recipe. You can change it on the admin page."},"language":{"$ref":"#/components/schemas/Language"}}},"Language":{"type":"string","enum":["en","de"],"default":"en","description":"Language of the public page, the same for everybody. It also decides the plural of units that exist in\nseveral languages, such as Tube. Best always send it.\n"},"Item":{"type":"object","additionalProperties":false,"required":["name"],"dependentRequired":{"unit":["amount"]},"properties":{"name":{"type":"string","minLength":1,"maxLength":100,"description":"The item only, without an amount. Bring! uses it to pick icon and section.","examples":["Carrots"]},"amount":{"type":"number","minimum":0.001,"maximum":1000000,"description":"Amount to buy, rounded to three decimal places. Leave it out if it does not matter.","examples":[500]},"unit":{"type":"string","minLength":1,"maxLength":20,"description":"Free text such as g, ml or tbsp. Leave it out for things you count.","examples":["g"]},"note":{"type":"string","minLength":1,"maxLength":200,"description":"Extra information, shown next to the amount in Bring!.","examples":["fresh"]}}},"List":{"type":"object","required":["id","title","language","url","bringUrl","createdAt","expiresAt"],"properties":{"id":{"type":"string","pattern":"^[a-f0-9]{32}$"},"title":{"type":"string"},"language":{"$ref":"#/components/schemas/Language"},"url":{"type":"string","format":"uri","description":"Public page of the list. Share this link, for example with friends."},"bringUrl":{"type":"string","format":"uri","description":"Opens the list in Bring!. Open this link on your phone."},"createdAt":{"type":"string","format":"date-time"},"expiresAt":{"type":"string","format":"date-time"}}},"Recipe":{"type":"object","required":["id","title","language","servings","minutes","shared","url","bringUrl","createdAt"],"properties":{"id":{"type":"string","pattern":"^[a-f0-9]{32}$"},"title":{"type":"string"},"language":{"$ref":"#/components/schemas/Language"},"servings":{"type":"integer"},"minutes":{"type":["integer","null"]},"shared":{"type":"boolean"},"url":{"type":["string","null"],"format":"uri","description":"Public page of the recipe, null if it is not shared."},"bringUrl":{"type":["string","null"],"format":"uri","description":"Opens the recipe in Bring!, null if it is not shared."},"createdAt":{"type":"string","format":"date-time"}}},"Problem":{"type":"object","required":["title","status"],"properties":{"title":{"type":"string"},"status":{"type":"integer"},"detail":{"type":"string"},"errors":{"type":"array","items":{"type":"object","required":["pointer","message"],"properties":{"pointer":{"type":"string","description":"JSON Pointer to the invalid field"},"message":{"type":"string"}}}}}}}}}
JSON];
