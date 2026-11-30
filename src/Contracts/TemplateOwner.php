<?php

namespace ApiMedia\Templates\Contracts;

interface TemplateOwner
{
    public function templateStorageTable(): string;
}
