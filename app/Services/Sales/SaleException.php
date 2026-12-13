<?php

namespace App\Services\Sales;

use DomainException;

/** Operazione sulla pratica non consentita: il messaggio è mostrato all'utente. */
class SaleException extends DomainException {}
