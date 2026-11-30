<?php

namespace ApiMedia\Templates;

interface TemplateOwner
{
    public function templateStorageTable(): string;
}
