<?php

namespace App\Services\Vehicles;

use DomainException;

/** Operazione non consentita sul veicolo: il messaggio è mostrato all'utente. */
class VehicleException extends DomainException {}
