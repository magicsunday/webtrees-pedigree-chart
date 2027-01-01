<?php

/**
 * This file is part of the package magicsunday/webtrees-pedigree-chart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\PedigreeChart;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\TextDirection;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\PedigreeChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ChartService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use MagicSunday\Webtrees\ModuleBase\Contract\ModuleAssetUrlInterface;
use MagicSunday\Webtrees\ModuleBase\Traits\ModuleCustomTrait;
use MagicSunday\Webtrees\ModuleBase\View\SharedViews;
use MagicSunday\Webtrees\PedigreeChart\Facade\DataFacade;
use MagicSunday\Webtrees\PedigreeChart\Module\ChartTrait;
use MagicSunday\Webtrees\PedigreeChart\Module\ConfigTrait;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Pedigree chart module class.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-pedigree-chart/
 */
final class Module extends PedigreeChartModule implements RequestHandlerInterface, ModuleAssetUrlInterface, ModuleCustomInterface, ModuleConfigInterface
{
    use ModuleCustomTrait;
    use ChartTrait;
    use ConfigTrait;

    // webtrees 2.3 names a route after its controller class.
    private const string ROUTE_DEFAULT = self::class;

    private const string ROUTE_DEFAULT_URL = '/tree/{tree}/webtrees-pedigree-chart/{xref}';

    private const string GITHUB_REPO = 'magicsunday/webtrees-pedigree-chart';

    /**
     * The name of the module author.
     */
    public const string CUSTOM_AUTHOR = 'Rico Sonntag';

    /**
     * The version of the module. It names the bundle file of the chart script.
     */
    public const string CUSTOM_VERSION = '2.9.4-dev';

    /**
     * Webtrees renders this URL as the "For more information, see …" link
     * inside the "An upgrade is available" notice on the admin home
     * (control-panel.phtml) and on the Modules admin pages. Pointed at the
     * GitHub /releases/latest page so admins who notice an available update
     * land directly on the release notes — including the "Manual / FTP
     * installation" banner and the install-ready asset zip.
     */
    public const string CUSTOM_SUPPORT_URL = 'https://github.com/' . self::GITHUB_REPO . '/releases/latest';

    public const string CUSTOM_LATEST_VERSION = 'https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest';

    /**
     * The configuration instance.
     */
    private Configuration $configuration;

    /**
     * Constructor.
     *
     * @param ChartService $chartService
     * @param DataFacade   $dataFacade
     */
    public function __construct(
        ChartService $chartService,
        private DataFacade $dataFacade,
    ) {
        parent::__construct($chartService);
    }

    /**
     * Initialization. Registers the route and the views of this module and the shared views of
     * module-base.
     *
     * @return void
     *
     */
    #[Override]
    public function boot(): void
    {
        // The route's controller is this module, which webtrees takes from its container.
        Registry::container()->set(self::class, $this);
        Registry::routeFactory()
            ->routeMap()
            ->add(self::ROUTE_DEFAULT_URL, self::class);

        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
        SharedViews::register();
    }

    /**
     * How should this module be identified in the control panel, etc.?
     *
     * @return string
     */
    #[Override]
    public function title(): string
    {
        return I18N::translate('Pedigree chart');
    }

    /**
     * A sentence describing what this module does.
     *
     * @return string
     */
    #[Override]
    public function description(): string
    {
        return I18N::translate('A pedigree chart of an individual’s ancestors.');
    }

    /**
     * Where does this module store its resources?
     *
     * @return string
     */
    #[Override]
    public function resourcesFolder(): string
    {
        return __DIR__ . '/../resources/';
    }

    /**
     * Handles a request and produces a response.
     *
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $xref = Validator::attributes($request)->isXref()->string('xref');
        $user = Validator::attributes($request)->user();
        $ajax = Validator::queryParams($request)->boolean('ajax', false);

        $this->configuration = new Configuration($request, $this);

        // Convert POST requests into GET requests for pretty URLs.
        // This also updates the name above the form, which won't get updated if only a POST request is used
        if ($request->getMethod() === HttpRequestMethod::POST->value) {
            return redirect(
                route(
                    self::ROUTE_DEFAULT,
                    [
                        'tree' => $tree->name(),
                        // The xref identifies the individual, not a chart setting
                        'xref' => Validator::parsedBody($request)->string('xref', ''),
                        ...$this->configuration->getRouteToggleParams(),
                    ]
                )
            );
        }

        Auth::checkComponentAccess($this, ModuleChartInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make($xref, $tree);
        $individual = Auth::checkIndividualAccess($individual, false, true);

        if ($ajax) {
            $this->layout = $this->name() . '::layouts/ajax';

            $this->dataFacade
                ->setModule($this)
                ->setConfiguration($this->configuration)
                ->setRoute(self::ROUTE_DEFAULT);

            return $this->viewResponse(
                $this->name() . '::modules/pedigree-chart/chart',
                [
                    'id'            => uniqid(),
                    'data'          => $this->dataFacade->createTreeStructure($individual),
                    'configuration' => $this->configuration,
                    'chartParams'   => $this->getChartParameters($tree),
                    'javascript'    => $this->assetUrl('js/pedigree-chart-' . self::CUSTOM_VERSION . '.min.js'),
                ]
            );
        }

        return $this->viewResponse(
            $this->name() . '::modules/pedigree-chart/page',
            [
                'ajaxUrl'       => $this->getAjaxRoute($individual, $xref),
                'title'         => $this->pageTitle($individual),
                'moduleName'    => $this->name(),
                'individual'    => $individual,
                'tree'          => $tree,
                'configuration' => $this->configuration,
                'stylesheets'   => $this->getStylesheets(),
                'javascript'    => $this->assetUrl('js/pedigree-chart-page.min.js'),
            ]
        );
    }

    /**
     * Collects and returns the required chart data.
     *
     * @param Tree $tree
     *
     * @return array{rtl: bool, nameAbbreviation: string, labels: array{zoom: string, move: string}}
     */
    private function getChartParameters(Tree $tree): array
    {
        return [
            'rtl'              => I18N::textDirection() === TextDirection::RTL,
            'nameAbbreviation' => $this->configuration
                ->getNameAbbreviation()
                ->resolve($tree->getPreference('SURNAME_TRADITION'))
                ->value,
            'labels' => [
                'zoom' => I18N::translate('Use Ctrl + scroll to zoom in the view'),
                'move' => I18N::translate('Move the view with two fingers'),
            ],
        ];
    }

    /**
     * Builds the chart's AJAX endpoint URL forwarding the current form state,
     * so the partial rebuild reflects the user's selections instead of falling
     * back to module preference defaults.
     */
    private function getAjaxRoute(Individual $individual, string $xref): string
    {
        // Forward every parameter the user can change on the form so the AJAX
        // request rebuilding the chart partial sees the current selection
        // instead of falling back to module preference defaults.
        return $this->chartUrl(
            $individual,
            [
                'ajax' => true,
                'xref' => $xref,
                ...$this->configuration->getRouteToggleParams(),
            ]
        );
    }

    /**
     * Returns a list of used stylesheets with this module.
     *
     * @return array{string, string}
     */
    private function getStylesheets(): array
    {
        return [
            $this->assetUrl('css/pedigree-chart.css'),
            $this->assetUrl('css/svg.css'),
        ];
    }
}
