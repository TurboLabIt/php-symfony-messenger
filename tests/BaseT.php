<?php
namespace TurboLabIt\MessengersBundle\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;


abstract class BaseT extends TestCase
{
    const TESTED_SERVICE_FQN = null;

    protected static KernelT $kernelT;


    #[\Override]
    protected function setUp() :void
    {
        static::$kernelT = new KernelT('test', true);
        static::$kernelT->boot();
    }


    protected function getInstance()
    {
        $service = $this->getService(static::TESTED_SERVICE_FQN);
        $this->assertInstanceOf(static::TESTED_SERVICE_FQN, $service);
        return $service;
    }


    protected static function getService(string $name)
    {
        $container = static::$kernelT->getContainer();
        $service = $container->get($name);
        return $service;
    }
}


//<editor-fold defaultstate="collapsed" desc="*** SYMFONY KERNEL ***">
use Symfony\Component\HttpKernel\Kernel;
use TurboLabIt\MessengersBundle\TurboLabItMessengersBundle;

class KernelT extends Kernel
{
    use MicroKernelTrait;

    #[\Override]
    public function registerBundles(): iterable
    {
        return [
            new FrameworkBundle(),
            new TurboLabItMessengersBundle()
        ];
    }
}
//</editor-fold>
