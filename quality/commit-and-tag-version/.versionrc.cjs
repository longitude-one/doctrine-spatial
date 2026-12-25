const config = require('./.versionrc.json');

module.exports = {
  ...config,
  writerOpts: {
    finalizeContext(context) {
      const suffix = ` — ${context.version}`;

      return {
        ...context,
        commitGroups: context.commitGroups?.map((group) => ({
          ...group,
          title: group.title ? `${group.title}${suffix}` : group.title,
        })),
        noteGroups: context.noteGroups?.map((group) => ({
          ...group,
          // The preset already supplies the warning symbol for breaking changes.
          title: `${group.title}${suffix}`,
        })),
      };
    },
  },
};
