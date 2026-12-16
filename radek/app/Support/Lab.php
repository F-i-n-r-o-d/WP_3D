<?php

namespace App\Support;

/**
 * The choices of the training lab with their Czech names and one sentence each.
 * The new-run form offers them and the run page names what was chosen.
 * The keys are the values saved with the run and read by App\Neuro.
 */
class Lab
{
    /** Activation function of the hidden layer (NeuralNetwork::activate). */
    public const ACTIVATIONS = [
        'tanh' => ['Tanh', 'Hladká křivka mezi −1 a 1: neuron umí říct ano i ne. Bezpečná volba.'],
        'relu' => ['ReLU', 'Záporný součet zahodí, kladný pustí dál beze změny. Nejběžnější funkce dnešních sítí.'],
        'silu' => ['SiLU', 'ReLU s hladkým ohybem (x · sigmoid x). Používají ji moderní modely.'],
        'sigmoid' => ['Sigmoid', 'Hladká křivka mezi 0 a 1. Klasika z prvních neuronových sítí.'],
    ];

    /** How the next generation is made (Evolution::nextGenerationWithLineage). */
    public const OPTIMIZERS = [
        'genetic' => ['Genetický algoritmus', 'Dva rodiče vyhrají turnaj, dítě zdědí váhy po obou a část se jich zmutuje.'],
        'strategy' => ['Evoluční strategie', 'Bez křížení: nejlepší čtvrtina aut se kopíruje a každá kopie se zmutuje.'],
        'random' => ['Náhodné hledání', 'Žádné učení, každá generace jsou nová náhodná auta. Laťka, kterou má učení porazit.'],
        'policy_gradient' => ['Policy gradient (RL)', 'Zpětnovazební učení: jedna strategie, auta jsou její zašuměné vzorky. Strategie se posune směrem, kterým jely ty lepší.'],
    ];

    /** How a bred child takes genes from its two parents. */
    public const CROSSOVERS = [
        'uniform' => ['Rovnoměrné', 'U každé váhy se hodí mincí, po kterém rodiči bude.'],
        'one_point' => ['Jednobodové', 'Začátek genomu po rodiči A, zbytek po rodiči B.'],
    ];

    /** What the cars are rewarded for (Simulation::drive). */
    public const SCORINGS = [
        'distance_time' => ['Vzdálenost a čas', 'Dojet co nejdál a v cíli se počítá každý ušetřený krok.'],
        'distance' => ['Jen vzdálenost', 'Stačí dojet. Auta v cíli jsou si rovna, takže nic netlačí na rychlost.'],
        'speed' => ['Průměrná rychlost', 'Odmění i rychlý náraz do trávy. Ukázka, jak špatně zvolené skóre pokazí učení.'],
    ];

    /** Czech name of one chosen value, for example Lab::name(Lab::ACTIVATIONS, 'relu') = "ReLU". */
    public static function name(array $choices, string $value): string
    {
        return $choices[$value][0] ?? $value;
    }
}
