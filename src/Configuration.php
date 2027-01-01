<?php

/**
 * This file is part of the package magicsunday/webtrees-pedigree-chart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\PedigreeChart;

use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\TextDirection;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\PedigreeChartModule;
use Fisharebest\Webtrees\Validator;
use MagicSunday\Webtrees\ModuleBase\Model\NameAbbreviation;
use MagicSunday\Webtrees\PedigreeChart\Support\ContextText;
use Psr\Http\Message\ServerRequestInterface;

use function preg_match;

/**
 * Configuration class.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-pedigree-chart/
 */
final class Configuration
{
    /**
     * Tree layout variants.
     *
     * @see PedigreeChartModule
     */
    public const string LAYOUT_TOPBOTTOM = PedigreeChartModule::STYLE_DOWN;

    public const string LAYOUT_BOTTOMTOP = PedigreeChartModule::STYLE_UP;

    public const string LAYOUT_LEFTRIGHT = PedigreeChartModule::STYLE_RIGHT;

    public const string LAYOUT_RIGHTLEFT = PedigreeChartModule::STYLE_LEFT;

    /**
     * The default number of generations to display.
     */
    public const int DEFAULT_GENERATIONS = 4;

    /**
     * Minimum number of displayable generations.
     */
    public const int MIN_GENERATIONS = 2;

    /**
     * Maximum number of displayable generations.
     */
    public const int MAX_GENERATIONS = 25;

    /**
     * Tree layout.
     */
    public const string DEFAULT_TREE_LAYOUT = self::LAYOUT_LEFTRIGHT;

    /**
     * Default base color for the paternal lineage (hex).
     */
    public const string PATERNAL_COLOR_DEFAULT = '#70a9cf';

    /**
     * Default base color for the maternal lineage (hex).
     */
    public const string MATERNAL_COLOR_DEFAULT = '#d06f94';

    /**
     * The pattern of an accepted lineage colour, a hash and six hex digits and
     * nothing else, a trailing line break included.
     */
    private const string HEX_COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/D';

    /**
     * The memoised route parameters, resolved on first use.
     *
     * @var array{generations: int, layout: string, openNewTabOnClick: string, showAlternativeName: string, showNicknames: string, showFamilyColors: string, paternalColor: string, maternalColor: string, showAddParentLinks: string, showDetailPanel: string}|null
     */
    private ?array $routeToggleParams = null;

    // The getters below are each called once per node while the tree is built.
    // AbstractModule::getPreference() runs a `module_setting` query on every
    // call and holds no cache, and Validator::__construct() re-scans all request
    // parameters for valid UTF-8, so both costs would scale with the size of the
    // chart. Each getter therefore returns its memoised value before doing
    // either, an assignment at the return site would be too late because the
    // validator is built above it.

    /**
     * The resolved number of generations to display, or null until first resolved.
     */
    private ?int $generations = null;

    /**
     * The resolved tree layout, or null until first resolved.
     */
    private ?string $layout = null;

    /**
     * Whether a click opens a new tab, or null until first resolved.
     */
    private ?bool $openNewTabOnClick = null;

    /**
     * Whether nicknames are shown, or null until first resolved.
     */
    private ?bool $showNicknames = null;

    /**
     * Whether the alternative name is shown, or null until first resolved.
     */
    private ?bool $showAlternativeName = null;

    /**
     * Whether the SVG export button is hidden, or null until first resolved.
     */
    private ?bool $hideSvgExport = null;

    /**
     * Whether the PNG export button is hidden, or null until first resolved.
     */
    private ?bool $hidePngExport = null;

    /**
     * Whether person boxes are colored by lineage, or null until first resolved.
     */
    private ?bool $showFamilyColors = null;

    /**
     * The resolved paternal color, or null until first resolved.
     */
    private ?string $paternalColor = null;

    /**
     * The resolved maternal color, or null until first resolved.
     */
    private ?string $maternalColor = null;

    /**
     * Whether the add-parent placeholders are shown, or null until first resolved.
     */
    private ?bool $showAddParentLinks = null;

    /**
     * The resolved name-abbreviation strategy, or null until first resolved.
     */
    private ?NameAbbreviation $nameAbbreviation = null;

    /**
     * Whether the detail panel is shown, or null until first resolved.
     */
    private ?bool $showDetailPanel = null;

    /**
     * Configuration constructor.
     *
     * @param ServerRequestInterface $request
     * @param AbstractModule         $module
     */
    public function __construct(
        /**
         * The current request instance.
         */
        private readonly ServerRequestInterface $request,
        private readonly AbstractModule $module,
    ) {
    }

    /**
     * Returns the validator for whichever side of the request carries the
     * parameters.
     *
     * Not memoised: every caller is a getter that returns its own memoised value
     * before reaching this, so it runs at most once per setting per request.
     */
    private function requestValidator(): Validator
    {
        if ($this->request->getMethod() === HttpRequestMethod::POST->value) {
            return Validator::parsedBody($this->request);
        }

        return Validator::queryParams($this->request);
    }

    /**
     * Returns the number of generations to display.
     *
     * @return int
     */
    public function getGenerations(): int
    {
        if ($this->generations !== null) {
            return $this->generations;
        }

        $validator = $this->requestValidator();

        return $this->generations = $validator
            ->isBetween(self::MIN_GENERATIONS, self::MAX_GENERATIONS)
            ->integer(
                'generations',
                (int) $this->module->getPreference(
                    'default_generations',
                    (string) self::DEFAULT_GENERATIONS
                )
            );
    }

    /**
     * Returns a list of possible selectable generations.
     *
     * @return string[]
     */
    public function getGenerationsList(): array
    {
        $result = [];

        foreach (range(self::MIN_GENERATIONS, self::MAX_GENERATIONS) as $value) {
            $result[$value] = I18N::number($value);
        }

        return $result;
    }

    /**
     * Returns the tree layout.
     *
     * @return string
     */
    public function getLayout(): string
    {
        if ($this->layout !== null) {
            return $this->layout;
        }

        $validator = $this->requestValidator();

        return $this->layout = $validator
            ->isInArray([
                self::LAYOUT_BOTTOMTOP,
                self::LAYOUT_LEFTRIGHT,
                self::LAYOUT_RIGHTLEFT,
                self::LAYOUT_TOPBOTTOM,
            ])
            ->string(
                'layout',
                $this->module->getPreference(
                    'default_layout',
                    self::DEFAULT_TREE_LAYOUT
                )
            );
    }

    /**
     * Returns the available tree layouts.
     *
     * @return string[]
     */
    public function getLayouts(): array
    {
        $left   = view('icons/pedigree-left') . ContextText::resolve(I18N::translateContext('webtrees-pedigree-chart', 'left'), 'left');
        $right  = view('icons/pedigree-right') . ContextText::resolve(I18N::translateContext('webtrees-pedigree-chart', 'right'), 'right');
        $top    = view('icons/pedigree-up') . ContextText::resolve(I18N::translateContext('webtrees-pedigree-chart', 'up'), 'up');
        $bottom = view('icons/pedigree-down') . ContextText::resolve(I18N::translateContext('webtrees-pedigree-chart', 'down'), 'down');

        if (I18N::textDirection() === TextDirection::RTL) {
            return [
                self::LAYOUT_LEFTRIGHT => $left,
                self::LAYOUT_RIGHTLEFT => $right,
                self::LAYOUT_BOTTOMTOP => $top,
                self::LAYOUT_TOPBOTTOM => $bottom,
            ];
        }

        return [
            self::LAYOUT_RIGHTLEFT => $left,
            self::LAYOUT_LEFTRIGHT => $right,
            self::LAYOUT_BOTTOMTOP => $top,
            self::LAYOUT_TOPBOTTOM => $bottom,
        ];
    }

    /**
     * Returns whether to open a new browser window/tab on left-click on an
     * individual or not.
     *
     * @return bool
     */
    public function getOpenNewTabOnClick(): bool
    {
        if ($this->openNewTabOnClick !== null) {
            return $this->openNewTabOnClick;
        }

        $validator = $this->requestValidator();

        return $this->openNewTabOnClick = $validator
            ->boolean(
                'openNewTabOnClick',
                (bool) $this->module->getPreference(
                    'default_openNewTabOnClick',
                    '1'
                )
            );
    }

    /**
     * Returns true when the legacy GEDCOM `2 NICK` value should be displayed in
     * quotes between the given names and the surname (e.g. `Martin "Chalky"
     * White`). Default off so existing trees keep the post-2.0 webtrees
     * rendering.
     *
     * @return bool
     */
    public function getShowNicknames(): bool
    {
        if ($this->showNicknames !== null) {
            return $this->showNicknames;
        }

        $validator = $this->requestValidator();

        return $this->showNicknames = $validator
            ->boolean(
                'showNicknames',
                (bool) $this->module->getPreference(
                    'default_showNicknames',
                    '0'
                )
            );
    }

    /**
     * Returns whether to show the alternative name of an individual or not.
     *
     * @return bool
     */
    public function getShowAlternativeName(): bool
    {
        if ($this->showAlternativeName !== null) {
            return $this->showAlternativeName;
        }

        $validator = $this->requestValidator();

        return $this->showAlternativeName = $validator
            ->boolean(
                'showAlternativeName',
                (bool) $this->module->getPreference(
                    'default_showAlternativeName',
                    '0'
                )
            );
    }

    /**
     * Returns whether to hide the SVG export button or not.
     *
     * @return bool
     */
    public function getHideSvgExport(): bool
    {
        if ($this->hideSvgExport !== null) {
            return $this->hideSvgExport;
        }

        $validator = $this->requestValidator();

        return $this->hideSvgExport = $validator
            ->boolean(
                'hideSvgExport',
                (bool) $this->module->getPreference(
                    'default_hideSvgExport',
                    '0'
                )
            );
    }

    /**
     * Returns whether to hide the PNG export button or not.
     *
     * @return bool
     */
    public function getHidePngExport(): bool
    {
        if ($this->hidePngExport !== null) {
            return $this->hidePngExport;
        }

        $validator = $this->requestValidator();

        return $this->hidePngExport = $validator
            ->boolean(
                'hidePngExport',
                (bool) $this->module->getPreference(
                    'default_hidePngExport',
                    '0'
                )
            );
    }

    /**
     * Returns whether to color person boxes by paternal/maternal lineage.
     *
     * @return bool
     */
    public function getShowFamilyColors(): bool
    {
        if ($this->showFamilyColors !== null) {
            return $this->showFamilyColors;
        }

        $validator = $this->requestValidator();

        return $this->showFamilyColors = $validator
            ->boolean(
                'showFamilyColors',
                (bool) $this->module->getPreference(
                    'default_showFamilyColors',
                    '1'
                )
            );
    }

    /**
     * Returns the CSS hex color used to tint paternal-side person boxes.
     *
     * @return string
     */
    public function getPaternalColor(): string
    {
        return $this->paternalColor ??= $this->resolveColor('paternalColor', self::PATERNAL_COLOR_DEFAULT);
    }

    /**
     * Returns the CSS hex color used to tint maternal-side person boxes.
     *
     * @return string
     */
    public function getMaternalColor(): string
    {
        return $this->maternalColor ??= $this->resolveColor('maternalColor', self::MATERNAL_COLOR_DEFAULT);
    }

    /**
     * Resolves a lineage colour from the request and the module preference.
     *
     * Only a six digit hex colour is accepted, because the value is written into
     * an inline script and into the links of the chart. A request value that is
     * no hex colour falls back to the module preference, and a module
     * preference that is no hex colour falls back to the built-in default.
     *
     * @param string $name    The name of the request parameter
     * @param string $default The built-in default colour
     *
     * @return string
     */
    private function resolveColor(string $name, string $default): string
    {
        $stored = $this->module->getPreference('default_' . $name, $default);

        if (preg_match(self::HEX_COLOR_PATTERN, $stored) !== 1) {
            $stored = $default;
        }

        $requested = $this->requestValidator()->string($name, $stored);

        return preg_match(self::HEX_COLOR_PATTERN, $requested) === 1 ? $requested : $stored;
    }

    /**
     * Admin-only toggle that decides whether the chart renders a clickable
     * placeholder box for each missing parent slot. The box links to the
     * webtrees core "Add a parent" page so editors can fill the gap from within
     * the chart.
     *
     * @return bool
     */
    public function getShowAddParentLinks(): bool
    {
        if ($this->showAddParentLinks !== null) {
            return $this->showAddParentLinks;
        }

        $validator = $this->requestValidator();

        return $this->showAddParentLinks = $validator
            ->boolean(
                'showAddParentLinks',
                (bool) $this->module->getPreference(
                    'default_showAddParentLinks',
                    '0'
                )
            );
    }

    /**
     * Returns the dropdown options for the name-abbreviation strategy in the
     * admin config form. Keyed by the persisted enum value.
     *
     * @return array<string, string>
     */
    public function getNameAbbreviationList(): array
    {
        return [
            NameAbbreviation::Auto->value    => I18N::translate("Automatic (based on tree's surname tradition)"),
            NameAbbreviation::Given->value   => I18N::translate('Abbreviate given names first'),
            NameAbbreviation::Surname->value => I18N::translate('Abbreviate surnames first'),
        ];
    }

    /**
     * Returns the name-abbreviation strategy as a typed case. The request value
     * wins over the module preference; an unknown or stale value falls back to
     * {@see NameAbbreviation::Auto} instead of leaking through. The chart-render
     * path resolves Auto to Given/Surname via the tree's SURNAME_TRADITION before
     * serialising to the JS config — see {@see Module::getChartParameters()}.
     *
     * @return NameAbbreviation
     */
    public function getNameAbbreviation(): NameAbbreviation
    {
        if ($this->nameAbbreviation instanceof NameAbbreviation) {
            return $this->nameAbbreviation;
        }

        $validator = $this->requestValidator();

        $value = $validator
            ->string(
                'nameAbbreviation',
                $this->module->getPreference(
                    'default_nameAbbreviation',
                    NameAbbreviation::Auto->value
                )
            );

        return $this->nameAbbreviation = NameAbbreviation::tryFrom($value) ?? NameAbbreviation::Auto;
    }

    /**
     * Returns whether the detail panel with the facts of the selected person is
     * shown. It is off unless the request or the module preference turns it on.
     *
     * @return bool
     */
    public function getShowDetailPanel(): bool
    {
        if ($this->showDetailPanel !== null) {
            return $this->showDetailPanel;
        }

        $validator = $this->requestValidator();

        return $this->showDetailPanel = $validator
            ->boolean(
                'showDetailPanel',
                (bool) $this->module->getPreference(
                    'default_showDetailPanel',
                    '0'
                )
            );
    }

    /**
     * Returns the settings that have to travel with every URL the chart
     * navigates to: the re-centering link of each node, the redirect that turns
     * a form POST into a GET and the URL of the AJAX rebuild. All three read this
     * one list, so a setting cannot reach two of them and be missing from the
     * third.
     *
     * Clicking a person navigates to the page route afresh, so every setting the
     * re-centered page has to restore must travel in the URL. Otherwise that
     * setting silently falls back to the module preference default. The list is
     * therefore the user-settable form fields, not just what the data facade
     * reads. Several settings, such as the lineage colours and
     * `openNewTabOnClick`, are applied by the view rather than the facade and
     * still have to be forwarded. `showAddParentLinks` is the one entry without
     * a form field, because the data facade reads it while building the nodes.
     *
     * `nameAbbreviation` is deliberately absent. It is an admin preference with
     * no form field, so it resolves identically on the re-centered page.
     *
     * Memoised because the update route is built once per node, while
     * AbstractModule::getPreference() issues a database query on every call.
     * Resolving every setting per node would put the query count in linear
     * proportion to the tree size. The configuration is constructed per request,
     * so the resolved values cannot go stale within its lifetime.
     *
     * @return array{generations: int, layout: string, openNewTabOnClick: string, showAlternativeName: string, showNicknames: string, showFamilyColors: string, paternalColor: string, maternalColor: string, showAddParentLinks: string, showDetailPanel: string}
     */
    public function getRouteToggleParams(): array
    {
        return $this->routeToggleParams ??= [
            'generations'         => $this->getGenerations(),
            'layout'              => $this->getLayout(),
            'openNewTabOnClick'   => $this->getOpenNewTabOnClick() ? '1' : '0',
            'showAlternativeName' => $this->getShowAlternativeName() ? '1' : '0',
            'showNicknames'       => $this->getShowNicknames() ? '1' : '0',
            'showFamilyColors'    => $this->getShowFamilyColors() ? '1' : '0',
            'paternalColor'       => $this->getPaternalColor(),
            'maternalColor'       => $this->getMaternalColor(),
            'showAddParentLinks'  => $this->getShowAddParentLinks() ? '1' : '0',
            'showDetailPanel'     => $this->getShowDetailPanel() ? '1' : '0',
        ];
    }
}
