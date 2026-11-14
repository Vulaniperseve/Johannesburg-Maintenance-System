// Report Issue page: only show the issue types that match the chosen asset.
document.addEventListener('DOMContentLoaded', function () {
    var assetSelect = document.getElementById('asset_id');
    var issueSelect = document.getElementById('issue_type');
    if (!assetSelect || !issueSelect || !window.ISSUES_BY_ASSET) return;

    function fillIssues() {
        var option = assetSelect.options[assetSelect.selectedIndex];
        var type = option ? option.getAttribute('data-type') : null;
        var issues = (type && window.ISSUES_BY_ASSET[type]) || [];
        var wanted = issueSelect.getAttribute('data-selected');

        issueSelect.innerHTML = '';
        if (!issues.length) {
            issueSelect.add(new Option('Choose the asset first', ''));
            return;
        }
        issues.forEach(function (issue) {
            issueSelect.add(new Option(issue, issue, false, issue === wanted));
        });
    }

    assetSelect.addEventListener('change', function () {
        issueSelect.setAttribute('data-selected', '');
        fillIssues();
    });
    fillIssues();
});
