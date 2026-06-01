<?php

it('redirects the home page to the product list', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('products.index'));
});
