<?php

namespace App\Services\Users;

use DomainException;

/** Operazione sugli utenti rifiutata da una regola di sicurezza (messaggio mostrabile all'utente). */
class UserManagementException extends DomainException {}
