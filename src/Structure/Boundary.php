<?php

namespace Iliaal\NameParser\Structure;

enum Boundary
{
    case ParticleChain;
    case ParticleHead;
    case BeforeConnector;
    case AfterConnector;
    case GivenFamily;
    case BetweenSurnames;
    case InsideSurname;
    case GivenBlock;
}
