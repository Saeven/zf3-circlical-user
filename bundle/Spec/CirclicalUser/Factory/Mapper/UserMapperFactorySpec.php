<?php

namespace Spec\CirclicalUser\Factory\Mapper;

use CirclicalUser\Exception\ConfigurationException;
use CirclicalUser\Factory\Mapper\UserMapperFactory;
use CirclicalUser\Mapper\UserMapper;
use CirclicalUser\Provider\UserInterface;
use Doctrine\ORM\EntityManager;
use Laminas\ServiceManager\ServiceManager;
use PhpSpec\ObjectBehavior;
use stdClass;

class UserMapperFactorySpec extends ObjectBehavior
{
    function it_is_initializable()
    {
        $this->shouldHaveType(UserMapperFactory::class);
    }

    function it_creates_a_mapper_for_the_configured_user_entity(ServiceManager $serviceManager, EntityManager $entityManager, UserInterface $user)
    {
        // a Prophecy double's class is a real, loadable class that implements UserInterface
        $entityClass = get_class($user->getWrappedObject());
        $serviceManager->get('config')->willReturn($this->configWithEntity($entityClass));
        $serviceManager->get('doctrine.entitymanager.orm_default')->willReturn($entityManager);

        $mapper = $this->__invoke($serviceManager, UserMapper::class);
        $mapper->shouldBeAnInstanceOf(UserMapper::class);
        $mapper->getEntityManager()->shouldBe($entityManager);
    }

    function it_requires_a_user_entity_to_be_configured(ServiceManager $serviceManager)
    {
        $serviceManager->get('config')->willReturn(['circlical' => ['user' => []]]);
        $this->shouldThrow(ConfigurationException::class)->during('__invoke', [$serviceManager, UserMapper::class]);
    }

    function it_requires_the_user_entity_to_exist(ServiceManager $serviceManager)
    {
        $serviceManager->get('config')->willReturn($this->configWithEntity('Nowhere\Entity\User'));
        $this->shouldThrow(ConfigurationException::class)->during('__invoke', [$serviceManager, UserMapper::class]);
    }

    function it_requires_the_user_entity_to_implement_the_user_interface(ServiceManager $serviceManager)
    {
        $serviceManager->get('config')->willReturn($this->configWithEntity(stdClass::class));
        $serviceManager->get('doctrine.entitymanager.orm_default')->shouldNotBeCalled();
        $this->shouldThrow(ConfigurationException::class)->during('__invoke', [$serviceManager, UserMapper::class]);
    }

    private function configWithEntity(string $entityClass): array
    {
        return [
            'circlical' => [
                'user' => [
                    'doctrine' => [
                        'entity' => $entityClass,
                    ],
                ],
            ],
        ];
    }
}
